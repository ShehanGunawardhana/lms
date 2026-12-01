<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Attendance\AttendanceDashboard;
use App\Livewire\Station\AttendanceStation;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ScanLogsAndRateLimitingTest extends TestCase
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
            'name' => 'Imperial College',
            'slug' => 'imperial-college',
            'code' => 'IMP',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dean Office',
            'email' => 'dean@imp.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Gate Operator',
            'email' => 'gate@imp.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->marshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Maxwell',
            'email' => 'maxwell@imp.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'IMP-26-00007',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2005-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Computability & Logic',
            'subject' => 'Computer Science',
            'fee_amount' => 15000,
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
            'title' => 'Turing Machines',
            'date' => '2026-12-01',
            'starts_at' => '10:00:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        $tokenResult = app(QrService::class)->generateToken($this->student, $this->admin);
        $this->qrPayload = $tokenResult['payload'];

        RateLimiter::clear('attendance-scan-livewire:'.$this->marshal->id.'|127.0.0.1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_http_scan_endpoint_processes_valid_and_invalid_scans_and_logs_to_scan_logs(): void
    {
        // 1. Valid Check-in via HTTP scan endpoint
        $okResp = $this->actingAs($this->marshal)
            ->postJson(route('station.attendance.scan'), [
                'payload' => $this->qrPayload,
                'station' => 'North Turnstile',
            ]);

        $okResp->assertStatus(200)
            ->assertJson([
                'ok' => true,
                'result' => ScanResult::Ok->value,
                'tone' => 'green',
                'student' => [
                    'student_code' => 'IMP-26-00007',
                    'full_name' => 'Alan Turing',
                ],
                'attendance' => [
                    'status' => 'present',
                ],
            ]);

        // Verify scan_logs recorded with ip_address, station, and payload hash
        $this->assertDatabaseHas('scan_logs', [
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'session_id' => $this->session->id,
            'result' => ScanResult::Ok->value,
            'station' => 'North Turnstile',
            'raw_payload_hash' => hash('sha256', $this->qrPayload),
        ]);

        $log = ScanLog::latest('id')->first();
        $this->assertNotNull($log?->ip_address);

        // 2. Duplicate scan returns 422 and logs duplicate
        $dupResp = $this->actingAs($this->marshal)
            ->postJson(route('station.attendance.scan'), [
                'payload' => $this->qrPayload,
                'station' => 'North Turnstile',
            ]);

        $dupResp->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'result' => ScanResult::Duplicate->value,
                'tone' => 'amber',
            ]);

        // 3. Unknown token returns 422 and logs unknown
        $unknownResp = $this->actingAs($this->marshal)
            ->postJson(route('station.attendance.scan'), [
                'payload' => 'LP1.invalid_hash_payload_000',
                'station' => 'North Turnstile',
            ]);

        $unknownResp->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'result' => ScanResult::Unknown->value,
                'tone' => 'red',
            ]);

        $this->assertSame(3, ScanLog::count());
    }

    public function test_unauthorized_users_cannot_hit_scan_endpoint(): void
    {
        $this->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])
            ->assertUnauthorized();

        $studentUser = User::factory()->create(['institution_id' => $this->institution->id]);
        $studentUser->assignRole(RoleName::Student->value);

        $this->actingAs($studentUser)
            ->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])
            ->assertForbidden();
    }

    public function test_http_scan_endpoint_enforces_configurable_rate_limit(): void
    {
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.scan_rate_limit_per_min',
            'value' => '3',
            'type' => 'integer',
        ]);

        $rateKey = md5('attendance-scan'.$this->marshal->id.'|127.0.0.1');
        RateLimiter::clear($rateKey);

        // First 3 requests are processed (1st ok, 2nd & 3rd duplicate -> 422)
        $this->actingAs($this->marshal)->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])->assertStatus(200);
        $this->actingAs($this->marshal)->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])->assertStatus(422);
        $this->actingAs($this->marshal)->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload])->assertStatus(422);

        // 4th request within 60s hits rate limit -> 429 Too Many Requests
        $throttled = $this->actingAs($this->marshal)
            ->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload]);

        $throttled->assertStatus(429);
    }

    public function test_livewire_station_enforces_rate_limiting_and_audits_bursts(): void
    {
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.scan_rate_limit_per_min',
            'value' => '2',
            'type' => 'integer',
        ]);

        $component = Livewire::actingAs($this->marshal)->test(AttendanceStation::class);

        // 2 scans allowed
        $component->call('submitScan', 'LP1.probe_one')->assertSet('lastScanResult.result_value', ScanResult::Unknown->value);
        $component->call('submitScan', 'LP1.probe_two')->assertSet('lastScanResult.result_value', ScanResult::Unknown->value);

        // 3rd scan blocked by rate limiter
        $component->call('submitScan', 'LP1.probe_three')
            ->assertSet('lastScanResult.ok', false)
            ->assertSet('lastScanResult.result_value', 'rate_limited')
            ->assertSet('lastScanResult.tone', 'red')
            ->assertDispatched('station-scan-feedback', tone: 'red', playSound: true);

        // Audit log generated for rate-limit burst (§14)
        $this->assertTrue(Activity::where('event', 'attendance.scan_rate_limited')->exists());

        // Only 2 probe attempts reached scan_logs (3rd blocked before DB scan)
        $this->assertSame(2, ScanLog::count());
    }

    public function test_attendance_dashboard_displays_live_scan_logs_and_filters(): void
    {
        // Generate two scan attempts: 1 ok, 1 unknown
        $this->actingAs($this->marshal)->postJson(route('station.attendance.scan'), ['payload' => $this->qrPayload]);
        $this->actingAs($this->marshal)->postJson(route('station.attendance.scan'), ['payload' => 'LP1.fake_unknown_xyz']);

        $this->actingAs($this->marshal)
            ->get(route('attendance.dashboard'))
            ->assertOk()
            ->assertSee('Alan Turing')
            ->assertSee('IMP-26-00007')
            ->assertSee('Unrecognized Token');

        // Test Livewire filter by result = unknown
        Livewire::actingAs($this->admin)
            ->test(AttendanceDashboard::class)
            ->set('resultFilter', ScanResult::Unknown->value)
            ->assertSee('Unrecognized Token')
            ->assertDontSee('Alan Turing');
    }

    public function test_scan_log_policy_enforces_multi_tenancy_and_roles(): void
    {
        $log = ScanLog::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'session_id' => $this->session->id,
            'result' => ScanResult::Ok,
            'station' => 'Gate 1',
            'scanned_by' => $this->marshal->id,
        ]);

        $this->assertTrue($this->admin->can('view', $log));
        $this->assertTrue($this->marshal->can('view', $log));
        $this->assertFalse($this->teacher->can('view', $log));

        $otherInst = Institution::create([
            'name' => 'External Campus',
            'slug' => 'external-campus',
            'code' => 'EXT',
            'type' => 'institute',
            'is_active' => true,
        ]);
        $foreignMarshal = User::factory()->create([
            'institution_id' => $otherInst->id,
            'name' => 'External Marshal',
            'email' => 'ext@external.edu',
            'status' => 'active',
        ]);
        $foreignMarshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->assertFalse($foreignMarshal->can('view', $log));
    }
}
