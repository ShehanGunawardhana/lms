<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\WebPushChannelInterface;
use App\Enums\RoleName;
use App\Livewire\Profile\UserProfileManager;
use App\Livewire\Shared\NotificationBell;
use App\Livewire\Shared\NotificationCentre;
use App\Models\Institution;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationCentreAndWebPushTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $studentUser;

    private User $otherStudentUser;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->studentUser = $this->makeUser(RoleName::Student, 'Ada Lovelace');
        $this->otherStudentUser = $this->makeUser(RoleName::Student, 'Alan Turing');
        $this->adminUser = $this->makeUser(RoleName::Admin, 'Admin', with2fa: true);
    }

    public function test_notification_bell_centre_filtering_xss_and_idor_isolation(): void
    {
        // Guest redirected to login
        $this->get(route('notifications.index'))->assertRedirect(route('login'));

        $service = app(NotificationService::class);
        $service->send(
            user: $this->studentUser,
            eventType: 'announcement',
            title: 'Campus Reopening Notice',
            message: "Classes start Monday.\n<script>alert('xss')</script>",
            url: '/announcements',
        );
        $service->send(
            user: $this->studentUser,
            eventType: 'chat_message',
            title: 'New Message from Lecturer',
            message: 'Please review the notes',
            url: 'https://evil-phishing.example.com/steal',
        );

        // User loads /notifications & sees sidebar link + bell unread badge
        $this->actingAs($this->studentUser)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('In-App Notification Centre')
            ->assertSee('Campus Reopening Notice')
            ->assertDontSee("<script>alert('xss')</script>", false);

        $this->actingAs($this->adminUser)
            ->get(route('notifications.index'))
            ->assertOk();

        // NotificationBell shows unread count = 2, external URL neutralized to notifications.index on open
        /** @var DatabaseNotification $chatNotif */
        $chatNotif = $this->studentUser->notifications()->where('data->event_type', 'chat_message')->firstOrFail();

        Livewire::actingAs($this->studentUser)
            ->test(NotificationBell::class)
            ->assertSee('2')
            ->call('openNotification', $chatNotif->id)
            ->assertRedirect(route('notifications.index'));

        $chatNotif->refresh();
        $this->assertNotNull($chatNotif->read_at);

        // NotificationCentre filtering (unread vs read, event filter, search), markUnread, clearRead
        /** @var DatabaseNotification $annNotif */
        $annNotif = $this->studentUser->notifications()->where('data->event_type', 'announcement')->firstOrFail();

        Livewire::actingAs($this->studentUser)
            ->test(NotificationCentre::class)
            ->set('statusFilter', 'unread')
            ->assertSee('Campus Reopening Notice')
            ->assertDontSee('New Message from Lecturer')
            ->set('statusFilter', 'read')
            ->assertSee('New Message from Lecturer')
            ->assertDontSee('Campus Reopening Notice')
            ->set('statusFilter', 'all')
            ->set('eventFilter', 'announcement')
            ->assertSee('Campus Reopening Notice')
            ->assertDontSee('New Message from Lecturer')
            ->set('eventFilter', 'all')
            ->call('clearRead');

        $this->assertDatabaseMissing('notifications', ['id' => $chatNotif->id]);
        $this->assertDatabaseHas('notifications', ['id' => $annNotif->id]);

        // Mark all read via Bell
        Livewire::actingAs($this->studentUser)
            ->test(NotificationBell::class)
            ->call('markAllRead');
        $this->assertSame(0, $this->studentUser->unreadNotifications()->count());

        // IDOR check: otherStudentUser cannot open, mark read, or delete studentUser's notification
        Livewire::actingAs($this->otherStudentUser)
            ->test(NotificationCentre::class)
            ->call('markRead', $annNotif->id)
            ->assertNotFound();

        Livewire::actingAs($this->otherStudentUser)
            ->test(NotificationCentre::class)
            ->call('deleteNotification', $annNotif->id)
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', ['id' => $annNotif->id]);
    }

    public function test_pwa_web_push_subscriptions_vapid_delivery_and_preference_controls(): void
    {
        // Service worker contains push and notificationclick handlers
        $swContent = file_get_contents(public_path('sw.js'));
        $this->assertIsString($swContent);
        $this->assertStringContainsString("addEventListener('push'", $swContent);
        $this->assertStringContainsString("addEventListener('notificationclick'", $swContent);

        // 1. Register & deduplicate browser push subscription via HTTP endpoint
        $endpoint = 'https://fcm.googleapis.com/fcm/send/example-token-123';
        $payload = [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                'auth' => 'tBHItJI5svbpez7KI4CCXg',
            ],
            'contentEncoding' => 'aes128gcm',
        ];

        $this->actingAs($this->studentUser)
            ->postJson(route('push-subscriptions.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('status', 'subscribed');

        // Re-submitting updates same record instead of duplicating
        $this->actingAs($this->studentUser)
            ->postJson(route('push-subscriptions.store'), $payload)
            ->assertCreated();

        $this->assertSame(1, PushSubscription::where('user_id', $this->studentUser->id)->count());
        /** @var PushSubscription $sub */
        $sub = PushSubscription::where('user_id', $this->studentUser->id)->firstOrFail();

        // Cross-user IDOR: other user cannot delete student's push subscription
        Livewire::actingAs($this->otherStudentUser)
            ->test(NotificationCentre::class)
            ->call('removeSubscription', $sub->id)
            ->assertForbidden();

        // 2. NotificationService automatically includes 'push' for subscribed users, respecting 'push' preference opt-out
        $service = app(NotificationService::class);
        $channels = $service->send(
            user: $this->studentUser,
            eventType: 'announcement',
            title: 'Push Alert',
            message: 'Delivered to PWA device',
            url: '/announcements',
        );
        $this->assertContains('push', $channels);

        // Opt out of `push` via Profile Manager -> subsequent notification omits `push`
        Livewire::actingAs($this->studentUser)
            ->test(UserProfileManager::class)
            ->call('toggleNotification', 'announcement', 'push');

        $this->assertFalse($this->studentUser->fresh()->wantsNotification('announcement', 'push'));

        $channelsAfterOptOut = $service->send(
            user: $this->studentUser->fresh(),
            eventType: 'announcement',
            title: 'Push Muted',
            message: 'Should skip push',
        );
        $this->assertNotContains('push', $channelsAfterOptOut);

        // Re-enable push preference -> Send Test Push works cleanly
        Livewire::actingAs($this->studentUser)
            ->test(UserProfileManager::class)
            ->call('toggleNotification', 'announcement', 'push');

        Livewire::actingAs($this->studentUser)
            ->test(NotificationCentre::class)
            ->call('sendTestPush')
            ->assertSet('statusMessage', 'Test push notification dispatched to your registered device(s).');

        // 3. Verify VAPID HTTP push signing & 410 Gone auto-cleanup
        $opensslArgs = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        foreach (['C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $cnf) {
            if (file_exists($cnf)) {
                $opensslArgs['config'] = $cnf;
                break;
            }
        }
        $ecKey = openssl_pkey_new($opensslArgs);
        $this->assertNotFalse($ecKey);
        openssl_pkey_export(
            $ecKey,
            $privatePem,
            null,
            isset($opensslArgs['config']) ? ['config' => $opensslArgs['config']] : []
        );

        config()->set('portal.web_push.driver', 'vapid');
        config()->set('portal.web_push.vapid_public_key', 'BMockPublicKeyBase64Url');
        config()->set('portal.web_push.vapid_private_key', $privatePem);

        Http::fake([
            'https://fcm.googleapis.com/*' => Http::sequence()
                ->push('', 201)
                ->push('', 410),
        ]);

        $delivered = app(WebPushChannelInterface::class)->sendToUser(
            user: $this->studentUser,
            title: 'VAPID Ping',
            message: 'Signed JWT test',
        );
        $this->assertSame(1, $delivered);

        Http::assertSent(function ($request): bool {
            return $request->hasHeader('Authorization')
                && str_starts_with($request->header('Authorization')[0], 'vapid t=');
        });

        // Second call hits 410 Gone -> expired subscription is automatically removed
        $deliveredGone = app(WebPushChannelInterface::class)->sendToUser(
            user: $this->studentUser,
            title: 'VAPID Ping 2',
            message: 'Gone test',
        );
        $this->assertSame(0, $deliveredGone);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $sub->id]);

        // Unsubscribe endpoint also succeeds cleanly
        $this->actingAs($this->studentUser)
            ->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => $endpoint])
            ->assertOk()
            ->assertJsonPath('status', 'unsubscribed');
    }

    private function makeUser(RoleName $role, string $name, bool $with2fa = false): User
    {
        $user = User::create([
            'institution_id' => $this->institution->id,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'password' => bcrypt('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        if ($with2fa) {
            $user->forceFill([
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['code1'])),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        $user->assignRole($role->value);

        return $user;
    }
}
