<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Livewire\Admin\PortalSettingsManager;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PortalSettingsTest extends TestCase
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
            'locale' => 'en',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Academy',
            'slug' => 'horizon-academy',
            'type' => 'institute',
            'timezone' => 'UTC',
            'locale' => 'en',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser($this->institution->id, RoleName::Admin, 'Apex Admin', with2fa: true);
        $this->no2faAdmin = $this->makeUser($this->institution->id, RoleName::Admin, 'No 2FA Admin', with2fa: false);
        $this->otherInstAdmin = $this->makeUser($this->otherInstitution->id, RoleName::Admin, 'Horizon Admin', with2fa: true);
        $this->teacher = $this->makeUser($this->institution->id, RoleName::Teacher, 'Lecturer');
        $this->student = $this->makeUser($this->institution->id, RoleName::Student, 'Student');
    }

    public function test_route_rbac_2fa_and_cross_institution_isolation(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Institution & Portal Settings')
            ->assertSee('Portal Settings');

        $this->actingAs($this->no2faAdmin)
            ->get(route('admin.settings'))
            ->assertRedirect(route('two-factor.setup'));

        foreach ([$this->teacher, $this->student] as $denied) {
            $this->actingAs($denied)
                ->get(route('admin.settings'))
                ->assertForbidden();
        }

        // Updating settings as Horizon Academy admin leaves Apex Science untouched
        app(InstitutionContext::class)->set($this->otherInstitution);
        Livewire::actingAs($this->otherInstAdmin)
            ->test(PortalSettingsManager::class)
            ->set('institutionName', 'Horizon Updated')
            ->set('feesGraceDays', 14)
            ->call('save')
            ->assertHasNoErrors();

        app(InstitutionContext::class)->set($this->institution);
        $this->assertSame('Apex Science Institute', $this->institution->fresh()->name);
        $this->assertSame(7, (int) portal_setting('fees.grace_days'));
    }

    public function test_every_section_19_setting_persists_with_branding_and_resets_cleanly(): void
    {
        Storage::fake('private');
        Queue::fake();

        // 1x1 PNG binary
        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $logoFile = UploadedFile::fake()->createWithContent('apex_logo.png', $pngBinary);

        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('institutionName', 'Apex Campus Pro')
            ->set('institutionAddress', '123 Galle Road, Colombo')
            ->set('institutionPhone', '+94112223344')
            ->set('logoUpload', $logoFile)
            ->set('modulesNursery', false)
            ->set('modulesInstitute', true)
            ->set('studentIdFormat', 'APEX-{YYYY}-{SEQ4}')
            ->set('attendanceWindowBeforeMin', 45)
            ->set('attendanceWindowAfterMin', 20)
            ->set('attendanceLateAfterMin', 10)
            ->set('attendanceBlockIfUnpaid', true)
            ->set('attendanceScanRateLimitPerMin', 180)
            ->set('feesGraceDays', 10)
            ->set('feesReminderDaysBefore', 5)
            ->set('printingMaxPerMaterialPerMonth', 3)
            ->set('uploadsMaxSizeMb', 40)
            ->set('uploadsChunkSizeMb', 4)
            ->set('uploadsAllowedTypesInput', 'pdf, jpg, PNG, zip')
            ->set('uploadsZipMaxEntries', 150)
            ->set('uploadsZipMaxUncompressedMb', 120)
            ->set('submissionsAllowLate', false)
            ->set('submissionsLockAfterReview', false)
            ->set('quizLiveRequireCheckin', false)
            ->set('chatEnabled', false)
            ->set('chatHours', '09:00-17:30')
            ->set('chatRetentionDays', 180)
            ->set('notificationsChannels', ['mail', 'database', 'sms'])
            ->set('localeDefault', 'si')
            ->set('timezone', 'Asia/Colombo')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Portal settings updated successfully.');

        $this->institution->refresh();
        $this->assertSame('Apex Campus Pro', $this->institution->name);
        $this->assertSame('Asia/Colombo', $this->institution->timezone);
        $this->assertSame('si', $this->institution->locale);
        $this->assertNotNull($this->institution->logo_file_id);
        $this->assertDatabaseHas('file_assets', ['id' => $this->institution->logo_file_id, 'purpose' => 'branding']);
        /** @var FileAsset $logoAsset */
        $logoAsset = FileAsset::findOrFail($this->institution->logo_file_id);
        Storage::disk('private')->assertExists($logoAsset->path);

        app(InstitutionContext::class)->set($this->institution);
        $settings = app(SettingsService::class);

        $this->assertSame('123 Galle Road, Colombo', $settings->get('institution.address'));
        $this->assertSame('+94112223344', $settings->get('institution.phone'));
        $this->assertFalse($settings->get('modules.nursery'));
        $this->assertTrue($settings->get('modules.institute'));
        $this->assertSame('APEX-{YYYY}-{SEQ4}', $settings->get('student.id_format'));
        $this->assertSame(45, $settings->get('attendance.window_before_min'));
        $this->assertSame(20, $settings->get('attendance.window_after_min'));
        $this->assertSame(10, $settings->get('attendance.late_after_min'));
        $this->assertTrue($settings->get('attendance.block_if_unpaid'));
        $this->assertSame(180, $settings->get('attendance.scan_rate_limit_per_min'));
        $this->assertSame(10, $settings->get('fees.grace_days'));
        $this->assertSame(5, $settings->get('fees.reminder_days_before'));
        $this->assertSame(3, $settings->get('printing.max_per_material_per_month'));
        $this->assertSame(40, $settings->get('uploads.max_size_mb'));
        $this->assertSame(4, $settings->get('uploads.chunk_size_mb'));
        $this->assertSame(['pdf', 'jpg', 'png', 'zip'], $settings->get('uploads.allowed_types'));
        $this->assertSame(150, $settings->get('uploads.zip_max_entries'));
        $this->assertSame(120, $settings->get('uploads.zip_max_uncompressed_mb'));
        $this->assertFalse($settings->get('submissions.allow_late'));
        $this->assertFalse($settings->get('submissions.lock_after_review'));
        $this->assertFalse($settings->get('quiz.live.require_checkin'));
        $this->assertFalse($settings->get('chat.enabled'));
        $this->assertSame('09:00-17:30', $settings->get('chat.hours'));
        $this->assertSame(180, $settings->get('chat.retention_days'));
        $this->assertSame(['mail', 'database', 'sms'], $settings->get('notifications.channels'));
        $this->assertSame('si', $settings->get('locale.default'));
        $this->assertSame('Asia/Colombo', $settings->get('timezone'));

        $this->assertTrue(Activity::query()->where('event', 'settings.updated')->exists());

        // Reset defaults
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->call('resetToDefaults')
            ->assertSet('statusMessage', 'All portal settings restored to defaults.');

        $this->assertTrue($settings->get('modules.nursery'));
        $this->assertSame(365, $settings->get('chat.retention_days'));
        $this->assertNull($settings->get('chat.hours'));
        $this->assertSame('UTC', $this->institution->fresh()->timezone);
        $this->assertTrue(Activity::query()->where('event', 'settings.reset')->exists());
    }

    public function test_validation_rejects_unsafe_or_invalid_setting_values(): void
    {
        // Both modules disabled
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('modulesNursery', false)
            ->set('modulesInstitute', false)
            ->call('save')
            ->assertHasErrors(['modulesNursery']);

        // Student ID format without {SEQ...}
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('studentIdFormat', 'STATIC-ID')
            ->call('save')
            ->assertHasErrors(['studentIdFormat']);

        // Upload max > 50 MB or chunk > max
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('uploadsMaxSizeMb', 60)
            ->call('save')
            ->assertHasErrors(['uploadsMaxSizeMb']);

        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('uploadsMaxSizeMb', 5)
            ->set('uploadsChunkSizeMb', 8)
            ->call('save')
            ->assertHasErrors(['uploadsChunkSizeMb']);

        // Dangerous executable extension in allowed_types
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('uploadsAllowedTypesInput', 'pdf,php,exe')
            ->call('save')
            ->assertHasErrors(['uploadsAllowedTypesInput']);

        // Invalid chat hours, invalid timezone, empty notification channels
        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('chatHours', '25:99-17:00')
            ->call('save')
            ->assertHasErrors(['chatHours']);

        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('timezone', 'Mars/Olympus')
            ->call('save')
            ->assertHasErrors(['timezone']);

        Livewire::actingAs($this->admin)
            ->test(PortalSettingsManager::class)
            ->set('notificationsChannels', [])
            ->call('save')
            ->assertHasErrors(['notificationsChannels']);
    }

    private function makeUser(int $institutionId, RoleName $role, string $name, bool $with2fa = false): User
    {
        $user = User::create([
            'institution_id' => $institutionId,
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
