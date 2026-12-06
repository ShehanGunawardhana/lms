<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\SmsChannelInterface;
use App\Enums\RoleName;
use App\Livewire\Admin\NotificationTemplateManager;
use App\Models\Institution;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\GenericPortalNotification;
use App\Services\InstitutionContext;
use App\Services\NotificationService;
use App\Services\NotificationTemplateService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class NotificationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $no2faAdmin;

    private User $otherInstAdmin;

    private User $teacher;

    private User $student;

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

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Academy',
            'slug' => 'horizon-academy',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser($this->institution->id, RoleName::Admin, 'Admin User', with2fa: true);
        $this->no2faAdmin = $this->makeUser($this->institution->id, RoleName::Admin, 'No 2FA Admin', with2fa: false);
        $this->otherInstAdmin = $this->makeUser($this->otherInstitution->id, RoleName::Admin, 'Horizon Admin', with2fa: true);
        $this->teacher = $this->makeUser($this->institution->id, RoleName::Teacher, 'Dr. Physics');
        $this->student = $this->makeUser($this->institution->id, RoleName::Student, 'Ada Lovelace', phone: '+94771234567');
    }

    public function test_route_rbac_2fa_and_cross_institution_protection(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.notification-templates'))
            ->assertOk()
            ->assertSee('Notification Templates')
            ->assertSee('fee_due');

        $this->actingAs($this->no2faAdmin)
            ->get(route('admin.notification-templates'))
            ->assertRedirect(route('two-factor.setup'));

        foreach ([$this->teacher, $this->student] as $denied) {
            $this->actingAs($denied)
                ->get(route('admin.notification-templates'))
                ->assertForbidden();
        }

        // Policy & service reject cross-institution edits
        $template = app(NotificationTemplateService::class)->saveTemplate(
            actor: $this->admin,
            institutionId: $this->institution->id,
            eventType: 'fee_due',
            locale: 'en',
            subjectTemplate: 'Custom Subject',
            bodyTemplate: 'Custom Body',
        );

        $this->assertFalse(Gate::forUser($this->otherInstAdmin)->allows('update', $template));

        $this->expectException(AuthorizationException::class);
        app(NotificationTemplateService::class)->saveTemplate(
            actor: $this->otherInstAdmin,
            institutionId: $this->institution->id,
            eventType: 'fee_due',
            locale: 'en',
            subjectTemplate: 'Hacked',
            bodyTemplate: 'Hacked',
        );
    }

    public function test_admin_can_customize_preview_localize_pause_and_reset_notification_templates(): void
    {
        // 1. Admin edits English `fee_due` template via Livewire modal with live preview
        Livewire::actingAs($this->admin)
            ->test(NotificationTemplateManager::class)
            ->call('editTemplate', 'fee_due')
            ->assertSet('showEditModal', true)
            ->set('subjectTemplate', '[{{institution_name}}] Urgent: {{title}}')
            ->set('bodyTemplate', "Dear {{user_name}},\n{{message}}")
            ->set('smsTemplate', 'SMS {{institution_name}}: {{user_name}} - {{message}}')
            ->assertSee('Live Sample Preview')
            ->assertSee('[Apex Science Institute] Urgent: Sample Portal Update')
            ->call('saveTemplate')
            ->assertSet('showEditModal', false)
            ->assertSet('statusMessage', 'Notification template saved.');

        $this->assertTrue(Activity::query()->where('event', 'notification_template.updated')->exists());

        // 2. NotificationService dispatches using rendered custom template for mail/database & SMS
        Notification::fake();

        $smsMock = $this->mock(SmsChannelInterface::class);
        $smsMock->shouldReceive('send')
            ->once()
            ->with('+94771234567', 'SMS Apex Science Institute: Ada Lovelace - Physics fee due soon.')
            ->andReturn(true);

        app(NotificationService::class)->send(
            user: $this->student,
            eventType: 'fee_due',
            title: 'Monthly Tuition',
            message: 'Physics fee due soon.',
            overrideChannels: ['database', 'mail', 'sms'],
        );

        Notification::assertSentTo($this->student, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->title === '[Apex Science Institute] Urgent: Monthly Tuition'
                && $n->message === "Dear Ada Lovelace,\nPhysics fee due soon.";
        });

        // 3. Sinhala user falls back to custom English override until Sinhala override is added
        $this->student->update(['locale' => 'si']);
        Notification::fake();

        app(NotificationService::class)->send(
            user: $this->student->fresh(),
            eventType: 'fee_due',
            title: 'Monthly Tuition',
            message: 'Physics fee due soon.',
            overrideChannels: ['database'],
        );

        Notification::assertSentTo($this->student, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->title === '[Apex Science Institute] Urgent: Monthly Tuition';
        });

        // Customize Sinhala template -> Sinhala user now gets Sinhala template
        Livewire::actingAs($this->admin)
            ->test(NotificationTemplateManager::class)
            ->set('selectedLocale', 'si')
            ->call('editTemplate', 'fee_due')
            ->set('subjectTemplate', '[SI] {{title}}')
            ->set('bodyTemplate', 'ආයුබෝවන් {{user_name}} <script>alert(1)</script>')
            ->call('saveTemplate')
            ->assertDontSee('<script>alert(1)</script>', false);

        Notification::fake();
        app(NotificationService::class)->send(
            user: $this->student->fresh(),
            eventType: 'fee_due',
            title: 'Monthly Tuition',
            message: 'Physics fee due soon.',
            overrideChannels: ['database'],
        );

        Notification::assertSentTo($this->student, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->title === '[SI] Monthly Tuition'
                && str_starts_with($n->message, 'ආයුබෝවන් Ada Lovelace');
        });

        // 4. Pausing custom template (`isActive = false`) reverts delivery to built-in defaults
        Livewire::actingAs($this->admin)
            ->test(NotificationTemplateManager::class)
            ->set('selectedLocale', 'si')
            ->call('editTemplate', 'fee_due')
            ->set('isActive', false)
            ->call('saveTemplate');

        Livewire::actingAs($this->admin)
            ->test(NotificationTemplateManager::class)
            ->set('selectedLocale', 'en')
            ->call('editTemplate', 'fee_due')
            ->set('isActive', false)
            ->call('saveTemplate');

        Notification::fake();
        app(NotificationService::class)->send(
            user: $this->student->fresh(),
            eventType: 'fee_due',
            title: 'Monthly Tuition',
            message: 'Physics fee due soon.',
            overrideChannels: ['database'],
        );

        Notification::assertSentTo($this->student, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->title === 'Monthly Tuition'
                && $n->message === 'Physics fee due soon.';
        });

        // 5. Resetting removes override and logs audit
        Livewire::actingAs($this->admin)
            ->test(NotificationTemplateManager::class)
            ->set('selectedLocale', 'en')
            ->call('resetToDefault', 'fee_due')
            ->assertSet('statusMessage', 'Template reset to system default.');

        $this->assertNull(
            NotificationTemplate::where('institution_id', $this->institution->id)
                ->where('event_type', 'fee_due')
                ->where('locale', 'en')
                ->first()
        );
        $this->assertTrue(Activity::query()->where('event', 'notification_template.reset')->exists());
    }

    private function makeUser(
        int $institutionId,
        RoleName $role,
        string $name,
        bool $with2fa = false,
        ?string $phone = null,
    ): User {
        $user = User::create([
            'institution_id' => $institutionId,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'phone' => $phone,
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
