<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\FreeCardService;
use App\Services\InstitutionContext;
use App\Services\QrService;
use App\Services\StudentStatusService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AttendanceServiceTest extends TestCase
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

    private AttendanceService $attendanceService;

    private QrService $qrService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Cambridge Science Hub',
            'slug' => 'cambridge-science',
            'code' => 'CSH',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Admin Director',
            'email' => 'admin@csh.edu',
            'status' => 'active',
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Gate Marshal',
            'email' => 'marshal@csh.edu',
            'status' => 'active',
        ]);
        $this->marshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Faraday',
            'email' => 'faraday@csh.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'CSH-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Analytical Engines 101',
            'subject' => 'Computing',
            'fee_amount' => 10000,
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
            'title' => 'Session 1: Algorithm Design',
            'date' => '2026-12-01',
            'starts_at' => '10:00:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        $this->qrService = app(QrService::class);
        $this->attendanceService = app(AttendanceService::class);

        $tokenData = $this->qrService->generateToken($this->student, $this->admin);
        $this->qrPayload = $tokenData['payload'];
    }

    public function test_scan_result_enum_completeness(): void
    {
        $expectedValues = [
            'ok',
            'duplicate',
            'outside_window',
            'not_enrolled',
            'revoked',
            'unknown',
            'blocked_unpaid',
        ];

        $actualValues = array_map(fn (ScanResult $case) => $case->value, ScanResult::cases());

        sort($expectedValues);
        sort($actualValues);

        $this->assertSame($expectedValues, $actualValues);
    }

    public function test_scan_result_ok_marks_present_within_before_and_on_time_window(): void
    {
        // 10 minutes before 10:00 start (within default 30 min window_before_min)
        $scanTime = Carbon::parse('2026-12-01 09:50:00', 'UTC');

        $response = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertTrue($response['ok']);
        $this->assertSame(ScanResult::Ok, $response['result']);
        $this->assertSame(AttendanceStatus::Present, $response['attendance_status']);
        $this->assertSame('green', $response['tone']);
        $this->assertSame($this->student->id, $response['student']?->id);
        $this->assertSame($this->session->id, $response['session']?->id);
        $this->assertTrue($this->attendanceService->hasCheckedIn($this->session, $this->student));

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $this->session->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present->value,
            'method' => AttendanceMethod::Qr->value,
        ]);

        $this->assertDatabaseHas('scan_logs', [
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'session_id' => $this->session->id,
            'result' => ScanResult::Ok->value,
        ]);
    }

    public function test_scan_result_ok_marks_late_after_configured_cutoff(): void
    {
        // Default late cutoff is 15 mins after 10:00 -> 10:15. Scanning at 10:16 must be Late.
        $scanTime = Carbon::parse('2026-12-01 10:16:00', 'UTC');

        $response = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertTrue($response['ok']);
        $this->assertSame(ScanResult::Ok, $response['result']);
        $this->assertSame(AttendanceStatus::Late, $response['attendance_status']);

        // Configure custom stricter late rule: 5 minutes
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.late_after_min',
            'value' => '5',
            'type' => 'integer',
        ]);

        // Create second session at 14:00, scan at 14:06 -> Late
        $afternoonSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'date' => '2026-12-01',
            'starts_at' => '14:00:00',
            'ends_at' => '16:00:00',
            'status' => 'scheduled',
        ]);

        $afternoonResponse = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            sessionId: $afternoonSession->id,
            scanTime: Carbon::parse('2026-12-01 14:06:00', 'UTC')
        );

        $this->assertTrue($afternoonResponse['ok']);
        $this->assertSame(AttendanceStatus::Late, $afternoonResponse['attendance_status']);
    }

    public function test_scan_result_duplicate_prevents_double_check_in_and_logs_attempt(): void
    {
        $firstTime = Carbon::parse('2026-12-01 09:55:00', 'UTC');
        $secondTime = Carbon::parse('2026-12-01 10:05:00', 'UTC');

        $first = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $firstTime
        );
        $this->assertTrue($first['ok']);
        $this->assertSame(ScanResult::Ok, $first['result']);

        // Second scan for the same session
        $second = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $secondTime
        );

        $this->assertFalse($second['ok']);
        $this->assertSame(ScanResult::Duplicate, $second['result']);
        $this->assertSame('amber', $second['tone']);
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->id)->where('student_id', $this->student->id)->count());

        $this->assertDatabaseHas('scan_logs', [
            'student_id' => $this->student->id,
            'session_id' => $this->session->id,
            'result' => ScanResult::Duplicate->value,
        ]);
    }

    public function test_scan_result_outside_window_rejects_early_or_late_scans(): void
    {
        // 45 minutes before 10:00 start -> outside 30-min default window
        $tooEarly = Carbon::parse('2026-12-01 09:15:00', 'UTC');
        $earlyResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $tooEarly
        );

        $this->assertFalse($earlyResp['ok']);
        $this->assertSame(ScanResult::OutsideWindow, $earlyResp['result']);
        $this->assertSame('red', $earlyResp['tone']);

        // 40 minutes after 10:00 start -> outside 30-min default after window
        $tooLate = Carbon::parse('2026-12-01 10:40:00', 'UTC');
        $lateResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $tooLate
        );

        $this->assertFalse($lateResp['ok']);
        $this->assertSame(ScanResult::OutsideWindow, $lateResp['result']);

        $this->assertSame(2, ScanLog::where('result', ScanResult::OutsideWindow->value)->count());
    }

    public function test_scan_result_not_enrolled_logs_and_rejects_unenrolled_student(): void
    {
        // Unenroll the student from the class
        Enrollment::where('student_id', $this->student->id)
            ->where('class_id', $this->schoolClass->id)
            ->delete();

        $scanTime = Carbon::parse('2026-12-01 10:00:00', 'UTC');

        // 1. Auto-detect mode
        $autoResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );
        $this->assertFalse($autoResp['ok']);
        $this->assertSame(ScanResult::NotEnrolled, $autoResp['result']);

        // 2. Explicit session mode
        $explicitResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            sessionId: $this->session->id,
            scanTime: $scanTime
        );
        $this->assertFalse($explicitResp['ok']);
        $this->assertSame(ScanResult::NotEnrolled, $explicitResp['result']);

        $this->assertSame(2, ScanLog::where('result', ScanResult::NotEnrolled->value)->count());
    }

    public function test_scan_result_revoked_rejects_revoked_tokens_and_suspended_or_left_students(): void
    {
        $scanTime = Carbon::parse('2026-12-01 10:00:00', 'UTC');

        // 1. Revoked token
        $this->qrService->revokeActiveToken($this->student, 'Reported lost card', $this->admin);
        $revokedResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );
        $this->assertFalse($revokedResp['ok']);
        $this->assertSame(ScanResult::Revoked, $revokedResp['result']);
        $this->assertSame('red', $revokedResp['tone']);

        // 2. Reissue active token, then suspend student
        $newToken = $this->qrService->reissueToken($this->student, 'Replacement issued', $this->admin);
        app(StudentStatusService::class)->suspend($this->student, 'Fee suspension test', $this->admin);

        $suspendedResp = $this->attendanceService->processScan(
            rawPayload: $newToken['payload'],
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );
        $this->assertFalse($suspendedResp['ok']);
        $this->assertSame(ScanResult::Revoked, $suspendedResp['result']);

        $this->assertSame(2, ScanLog::where('result', ScanResult::Revoked->value)->count());
    }

    public function test_scan_result_unknown_rejects_unrecognized_or_cross_institution_qr(): void
    {
        $scanTime = Carbon::parse('2026-12-01 10:00:00', 'UTC');

        $unknownResp = $this->attendanceService->processScan(
            rawPayload: 'LP1.invalid_unrecognized_qr_secret_12345',
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertFalse($unknownResp['ok']);
        $this->assertSame(ScanResult::Unknown, $unknownResp['result']);
        $this->assertNull($unknownResp['student']);
        $this->assertDatabaseHas('scan_logs', [
            'institution_id' => $this->institution->id,
            'result' => ScanResult::Unknown->value,
        ]);

        // Cross-institution isolation test
        $otherInstitution = Institution::create([
            'name' => 'Oxford Hub',
            'slug' => 'oxford-hub',
            'code' => 'OXF',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $crossInstResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $otherInstitution->id,
            scanTime: $scanTime
        );
        $this->assertFalse($crossInstResp['ok']);
        $this->assertSame(ScanResult::Unknown, $crossInstResp['result']);
    }

    public function test_scan_result_blocked_unpaid_when_setting_enabled_and_bypassed_with_free_card(): void
    {
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.block_if_unpaid',
            'value' => '1',
            'type' => 'boolean',
        ]);

        $scanTime = Carbon::parse('2026-12-01 10:00:00', 'UTC');

        // 1. Unpaid student is blocked
        $blockedResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertFalse($blockedResp['ok']);
        $this->assertSame(ScanResult::BlockedUnpaid, $blockedResp['result']);
        $this->assertFalse($blockedResp['payment_cleared']);
        $this->assertSame(0, AttendanceRecord::count());
        $this->assertDatabaseHas('scan_logs', [
            'student_id' => $this->student->id,
            'session_id' => $this->session->id,
            'result' => ScanResult::BlockedUnpaid->value,
        ]);

        // 2. Grant Full Free Card -> clears fee gating and allows check-in (§5.4, §7.4)
        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Merit Scholarship',
            'class_id' => $this->schoolClass->id,
            'starts_on' => now(),
        ], $this->admin);

        $clearedResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertTrue($clearedResp['ok']);
        $this->assertSame(ScanResult::Ok, $clearedResp['result']);
        $this->assertTrue($clearedResp['payment_cleared']);
    }

    public function test_overlapping_sessions_trigger_session_picker_and_confirm_selected(): void
    {
        $secondClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Discrete Mathematics',
            'subject' => 'Math',
            'fee_amount' => 9000,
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
            'title' => 'Session 1: Logic & Proofs',
            'date' => '2026-12-01',
            'starts_at' => '10:10:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        $scanTime = Carbon::parse('2026-12-01 10:00:00', 'UTC');

        // Without sessionId -> triggers session picker
        $pickerResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTime
        );

        $this->assertFalse($pickerResp['ok']);
        $this->assertTrue($pickerResp['requires_session_picker']);
        $this->assertCount(2, $pickerResp['eligible_sessions']);
        $this->assertNull($pickerResp['result']);

        // Confirm chosen session
        $confirmedResp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            sessionId: $secondSession->id,
            scanTime: $scanTime
        );

        $this->assertTrue($confirmedResp['ok']);
        $this->assertSame(ScanResult::Ok, $confirmedResp['result']);
        $this->assertSame($secondSession->id, $confirmedResp['session']?->id);
    }

    public function test_evaluates_scan_windows_using_institution_timezone(): void
    {
        $this->institution->update(['timezone' => 'Asia/Colombo']); // +05:30

        // Session is 10:00 local (+05:30) == 04:30 UTC
        $scanTimeUtc = Carbon::parse('2026-12-01 04:35:00', 'UTC');

        $resp = $this->attendanceService->processScan(
            rawPayload: $this->qrPayload,
            institutionId: $this->institution->id,
            scannedBy: $this->marshal,
            scanTime: $scanTimeUtc
        );

        $this->assertTrue($resp['ok']);
        $this->assertSame(ScanResult::Ok, $resp['result']);
        $this->assertSame(AttendanceStatus::Present, $resp['attendance_status']);
    }

    public function test_manual_attendance_requires_reason_and_logs_audit(): void
    {
        $record = $this->attendanceService->markManual(
            session: $this->session,
            student: $this->student,
            status: AttendanceStatus::Excused,
            reason: 'Medical appointment note submitted to dean',
            actor: $this->admin
        );

        $this->assertSame(AttendanceStatus::Excused, $record->status);
        $this->assertSame(AttendanceMethod::Manual, $record->method);
        $this->assertSame('Medical appointment note submitted to dean', $record->manual_reason);
        $this->assertFalse($this->attendanceService->hasCheckedIn($this->session, $this->student));

        $activity = Activity::where('event', 'attendance.manual')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->admin->id, $activity->causer_id);

        // Blank reason throws InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $this->attendanceService->markManual(
            session: $this->session,
            student: $this->student,
            status: AttendanceStatus::Present,
            reason: '   ',
            actor: $this->admin
        );
    }
}
