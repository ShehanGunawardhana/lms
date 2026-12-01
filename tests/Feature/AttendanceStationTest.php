<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Station\AttendanceStation;
use App\Models\ClassSession;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceStationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $marshal;

    private User $teacher;

    private Student $student;

    private SchoolClass $schoolClass;

    private ClassSession $session;

    private string $qrPayload;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Trinity Institute',
            'slug' => 'trinity-inst',
            'code' => 'TRI',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dean',
            'email' => 'dean@trinity.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Security Marshal',
            'email' => 'marshal@trinity.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->marshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Newton',
            'email' => 'newton@trinity.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $photoAsset = FileAsset::create([
            'institution_id' => $this->institution->id,
            'uuid' => (string) Str::uuid(),
            'disk' => 'private',
            'path' => 'students/photos/isaac.jpg',
            'original_name' => 'isaac.jpg',
            'mime_verified' => 'image/jpeg',
            'size' => 24500,
            'hash_sha256' => hash('sha256', 'isaac.jpg'),
            'kind' => 'image',
            'extension' => 'jpg',
            'uploaded_by' => $this->admin->id,
            'scan_status' => 'clean',
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'TRI-26-00011',
            'first_name' => 'Nikola',
            'last_name' => 'Tesla',
            'dob' => '2006-07-10',
            'photo_file_id' => $photoAsset->id,
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Alternating Current Systems',
            'subject' => 'Electrical Engineering',
            'room' => 'Lab 4',
            'fee_amount' => 14000,
        ]);

        $this->student->classes()->attach($this->schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $this->session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'title' => 'AC Fundamentals',
            'date' => '2026-12-01',
            'starts_at' => '10:00:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        $tokenResult = app(QrService::class)->generateToken($this->student, $this->admin);
        $this->qrPayload = $tokenResult['payload'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_authorized_staff_can_access_attendance_station(): void
    {
        $this->actingAs($this->marshal)
            ->get(route('station.attendance'))
            ->assertOk()
            ->assertSee('Ready for Next Student Pass')
            ->assertSee('USB Scanner Ready');

        $this->actingAs($this->admin)
            ->get(route('station.attendance'))
            ->assertOk();
    }

    public function test_unauthorized_roles_cannot_access_attendance_station(): void
    {
        $this->get(route('station.attendance'))->assertRedirect('/login');

        $studentUser = User::factory()->create(['institution_id' => $this->institution->id]);
        $studentUser->assignRole(RoleName::Student->value);
        $this->actingAs($studentUser)->get(route('station.attendance'))->assertForbidden();

        $this->actingAs($this->teacher)->get(route('station.attendance'))->assertForbidden();
    }

    public function test_station_usb_scan_marks_present_displays_photo_and_plays_green_sound(): void
    {
        Livewire::actingAs($this->marshal)
            ->test(AttendanceStation::class)
            ->set('qrPayload', $this->qrPayload)
            ->call('submitScan')
            ->assertSet('qrPayload', '')
            ->assertSet('lastScanResult.ok', true)
            ->assertSet('lastScanResult.tone', 'green')
            ->assertSet('lastScanResult.attendance_status', AttendanceStatus::Present->value)
            ->assertSet('lastScanResult.student.full_name', 'Nikola Tesla')
            ->assertSet('lastScanResult.student.student_code', 'TRI-26-00011')
            ->assertDispatched('station-scan-feedback', tone: 'green', playSound: true)
            ->assertSee('Nikola Tesla')
            ->assertSee('TRI-26-00011')
            ->assertSee('Alternating Current Systems')
            ->assertSee('Fee Unpaid');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $this->session->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present->value,
        ]);
    }

    public function test_station_handles_duplicate_and_revoked_and_unknown_scans_with_sound(): void
    {
        // 1. First scan succeeds (green)
        $component = Livewire::actingAs($this->marshal)
            ->test(AttendanceStation::class)
            ->set('qrPayload', $this->qrPayload)
            ->call('submitScan')
            ->assertSet('lastScanResult.tone', 'green');

        // 2. Duplicate scan produces amber warning
        $component
            ->set('qrPayload', $this->qrPayload)
            ->call('submitScan')
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', ScanResult::Duplicate->value)
            ->assertSet('lastScanResult.tone', 'amber')
            ->assertDispatched('station-scan-feedback', tone: 'amber', playSound: true);

        // 3. Unknown token produces red error
        $component
            ->set('qrPayload', 'LP1.nonexistent_token_999')
            ->call('submitScan')
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', ScanResult::Unknown->value)
            ->assertSet('lastScanResult.tone', 'red')
            ->assertDispatched('station-scan-feedback', tone: 'red', playSound: true)
            ->assertSee('Unrecognized QR Token');

        // 4. Revoked token produces red error
        app(QrService::class)->revokeActiveToken($this->student, 'Lost at library', $this->admin);
        $component
            ->set('qrPayload', $this->qrPayload)
            ->call('submitScan')
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', ScanResult::Revoked->value)
            ->assertSet('lastScanResult.tone', 'red');
    }

    public function test_station_displays_red_unpaid_warning_when_blocked_if_unpaid_enabled(): void
    {
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.block_if_unpaid',
            'value' => '1',
            'type' => 'boolean',
        ]);

        Livewire::actingAs($this->marshal)
            ->test(AttendanceStation::class)
            ->set('qrPayload', $this->qrPayload)
            ->call('submitScan')
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', ScanResult::BlockedUnpaid->value)
            ->assertSet('lastScanResult.tone', 'red')
            ->assertSet('lastScanResult.payment_cleared', false)
            ->assertDispatched('station-scan-feedback', tone: 'red', playSound: true)
            ->assertSee('Fee Unpaid');
    }

    public function test_station_displays_overlapping_session_picker_and_completes_selection(): void
    {
        $secondClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'High Frequency Coils',
            'subject' => 'Physics',
            'room' => 'Hall C',
            'fee_amount' => 12000,
        ]);

        $this->student->classes()->attach($secondClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $secondSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $secondClass->id,
            'title' => 'Tesla Coils Workshop',
            'date' => '2026-12-01',
            'starts_at' => '10:05:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        Livewire::actingAs($this->marshal)
            ->test(AttendanceStation::class)
            ->call('submitScan', $this->qrPayload)
            ->assertSet('lastScanResult.requires_picker', true)
            ->assertCount('pickerSessions', 2)
            ->assertSee('Pick Class Session for Check-In')
            ->assertSee('Alternating Current Systems')
            ->assertSee('High Frequency Coils')
            ->call('pickSession', $secondSession->id)
            ->assertSet('pickerSessions', [])
            ->assertSet('lastScanResult.ok', true)
            ->assertSet('lastScanResult.tone', 'green')
            ->assertSet('lastScanResult.session.class_title', 'High Frequency Coils');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $secondSession->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present->value,
        ]);
    }

    public function test_station_hardware_controls_camera_sound_and_clear_work(): void
    {
        Livewire::actingAs($this->marshal)
            ->test(AttendanceStation::class)
            ->assertSet('cameraActive', false)
            ->assertSet('soundEnabled', true)
            ->call('toggleCamera')
            ->assertSet('cameraActive', true)
            ->assertDispatched('station-camera-toggle', active: true)
            ->call('toggleSound')
            ->assertSet('soundEnabled', false)
            ->call('submitScan', $this->qrPayload)
            ->assertDispatched('station-scan-feedback', tone: 'green', playSound: false)
            ->call('clearDisplay')
            ->assertSet('lastScanResult', null);
    }

    public function test_station_respects_multi_tenancy_isolation(): void
    {
        $otherInst = Institution::create([
            'name' => 'MIT Portal',
            'slug' => 'mit-portal',
            'code' => 'MIT',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignMarshal = User::factory()->create([
            'institution_id' => $otherInst->id,
            'name' => 'MIT Marshal',
            'email' => 'marshal@mit.edu',
            'status' => 'active',
        ]);
        $foreignMarshal->assignRole(RoleName::AttendanceMarshal->value);

        app(InstitutionContext::class)->set($otherInst);

        Livewire::actingAs($foreignMarshal)
            ->test(AttendanceStation::class)
            ->call('submitScan', $this->qrPayload)
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', ScanResult::Unknown->value)
            ->assertSet('lastScanResult.tone', 'red');
    }
}
