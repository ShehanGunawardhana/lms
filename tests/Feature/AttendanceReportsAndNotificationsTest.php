<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\AttendanceReportManager;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ParentAbsenceNotification;
use App\Services\AttendanceReportService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceReportsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $marshal;

    private User $teacherA;

    private User $teacherB;

    private User $parentUser;

    private SchoolClass $classA;

    private SchoolClass $classB;

    private Student $studentOne;

    private Student $studentTwo;

    private Student $studentThree;

    private ClassSession $sessionA1;

    private ClassSession $sessionA2;

    private ClassSession $sessionB1;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 11:00:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'code' => 'ASI',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Academic Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Attendance Officer',
            'email' => 'marshal@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->marshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->teacherA = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Curie',
            'email' => 'curie@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherA->assignRole(RoleName::Teacher->value);

        $this->teacherB = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Gauss',
            'email' => 'gauss@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherB->assignRole(RoleName::Teacher->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Parent Marie',
            'email' => 'parent.marie@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'Mother',
        ]);

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $this->studentOne->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Mother',
            'is_primary' => true,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00002',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2006-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentThree = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00003',
            'first_name' => 'Carl',
            'last_name' => 'Gauss Jr',
            'dob' => '2006-04-30',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->classA = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'Applied Physics',
            'subject' => 'Physics',
            'status' => 'active',
        ]);

        $this->classB = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherB->id,
            'title' => 'Number Theory',
            'subject' => 'Mathematics',
            'status' => 'active',
        ]);

        $this->classA->students()->attach($this->studentOne->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->classA->students()->attach($this->studentTwo->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->classB->students()->attach($this->studentThree->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);

        $this->sessionA1 = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'date' => '2026-12-01',
            'starts_at' => '09:00:00',
            'ends_at' => '10:30:00',
            'status' => 'completed',
        ]);

        $this->sessionA2 = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'date' => '2026-11-30',
            'starts_at' => '09:00:00',
            'ends_at' => '10:30:00',
            'status' => 'completed',
        ]);

        $this->sessionB1 = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classB->id,
            'date' => '2026-12-01',
            'starts_at' => '14:00:00',
            'ends_at' => '15:30:00',
            'status' => 'completed',
        ]);

        // Ada: Absent on Dec 1 (unnotified), Present on Nov 30
        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->sessionA1->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Absent,
            'scanned_at' => Carbon::parse('2026-12-01 10:35:00', 'UTC'),
            'scanned_by' => $this->admin->id,
            'method' => AttendanceMethod::Manual,
            'manual_reason' => 'Unmarked at session close',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->sessionA2->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => Carbon::parse('2026-11-30 09:01:00', 'UTC'),
            'scanned_by' => $this->marshal->id,
            'method' => AttendanceMethod::Qr,
        ]);

        // Alan: Late on Dec 1, Excused on Nov 30
        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->sessionA1->id,
            'student_id' => $this->studentTwo->id,
            'status' => AttendanceStatus::Late,
            'scanned_at' => Carbon::parse('2026-12-01 09:22:00', 'UTC'),
            'scanned_by' => $this->marshal->id,
            'method' => AttendanceMethod::Qr,
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->sessionA2->id,
            'student_id' => $this->studentTwo->id,
            'status' => AttendanceStatus::Excused,
            'scanned_at' => Carbon::parse('2026-11-30 10:00:00', 'UTC'),
            'scanned_by' => $this->admin->id,
            'method' => AttendanceMethod::Manual,
            'manual_reason' => 'Medical note submitted',
        ]);

        // Carl (Teacher B's class): Present on Dec 1
        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->sessionB1->id,
            'student_id' => $this->studentThree->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => Carbon::parse('2026-12-01 14:00:00', 'UTC'),
            'scanned_by' => $this->marshal->id,
            'method' => AttendanceMethod::Qr,
        ]);
    }

    public function test_route_authorization_allows_staff_and_blocks_parents(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.attendance.reports'))
            ->assertOk()
            ->assertSee('Applied Physics')
            ->assertSee('Number Theory');

        $this->actingAs($this->marshal)
            ->get(route('admin.attendance.reports'))
            ->assertOk();

        $this->actingAs($this->teacherA)
            ->get(route('admin.attendance.reports'))
            ->assertOk()
            ->assertSee('Applied Physics')
            ->assertDontSee('Number Theory');

        $this->actingAs($this->parentUser)
            ->get(route('admin.attendance.reports'))
            ->assertForbidden();
    }

    public function test_report_service_aggregates_by_class_student_and_date(): void
    {
        $service = app(AttendanceReportService::class);

        $classSummary = $service->getClassSummaryReport(
            institutionId: $this->institution->id,
            fromDate: '2026-11-01',
            toDate: '2026-12-01',
        );

        $physics = $classSummary->firstWhere('class_id', $this->classA->id);
        $this->assertNotNull($physics);
        $this->assertSame(2, $physics['sessions_count']);
        $this->assertSame(2, $physics['enrolled_count']);
        $this->assertSame(1, $physics['present_count']);
        $this->assertSame(1, $physics['late_count']);
        $this->assertSame(1, $physics['absent_count']);
        $this->assertSame(1, $physics['excused_count']);
        $this->assertSame(4, $physics['total_records']);
        $this->assertSame(50.0, $physics['attendance_rate']);

        $studentSummary = $service->getStudentSummaryReport(
            institutionId: $this->institution->id,
            fromDate: '2026-11-01',
            toDate: '2026-12-01',
            search: 'Lovelace',
        );

        $this->assertCount(1, $studentSummary);
        $ada = $studentSummary->first();
        $this->assertSame(1, $ada['present_count']);
        $this->assertSame(1, $ada['absent_count']);
        $this->assertSame(50.0, $ada['attendance_rate']);

        $dec1Absences = $service->buildDateLogQuery(
            institutionId: $this->institution->id,
            fromDate: '2026-12-01',
            toDate: '2026-12-01',
            status: AttendanceStatus::Absent->value,
        )->get();

        $this->assertCount(1, $dec1Absences);
        $this->assertSame($this->studentOne->id, $dec1Absences->first()->student_id);
    }

    public function test_reports_isolate_multi_tenant_data_across_institutions(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Quantum Prep',
            'slug' => 'quantum-prep',
            'code' => 'QPR',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'title' => 'Top Secret Quantum',
            'subject' => 'Quantum Mechanics',
            'status' => 'active',
        ]);

        $otherStudent = Student::create([
            'institution_id' => $otherInstitution->id,
            'student_code' => 'QPR-26-00001',
            'first_name' => 'Secret',
            'last_name' => 'Scholar',
            'dob' => '2007-01-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $otherSession = ClassSession::create([
            'institution_id' => $otherInstitution->id,
            'class_id' => $otherClass->id,
            'date' => '2026-12-01',
            'starts_at' => '08:00:00',
            'ends_at' => '09:00:00',
            'status' => 'completed',
        ]);

        AttendanceRecord::create([
            'institution_id' => $otherInstitution->id,
            'session_id' => $otherSession->id,
            'student_id' => $otherStudent->id,
            'status' => AttendanceStatus::Absent,
            'scanned_at' => now(),
            'method' => AttendanceMethod::Manual,
        ]);

        Livewire::actingAs($this->admin)
            ->test(AttendanceReportManager::class)
            ->set('fromDate', '2026-11-01')
            ->assertSee('Applied Physics')
            ->assertDontSee('Top Secret Quantum')
            ->call('setReportMode', 'student')
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Secret Scholar');
    }

    public function test_livewire_reports_export_csv_xlsx_and_pdf(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(AttendanceReportManager::class)
            ->set('fromDate', '2026-11-01')
            ->set('toDate', '2026-12-01');

        $csvResponse = $component->call('exportCsv');
        $csvResponse->assertFileDownloaded();

        $xlsxResponse = $component->call('exportXlsx');
        $xlsxResponse->assertFileDownloaded();

        $pdfResponse = $component->call('exportPdf');
        $pdfResponse->assertFileDownloaded();
    }

    public function test_parent_absence_notifications_are_dispatched_and_idempotent(): void
    {
        Notification::fake();

        $service = app(AttendanceReportService::class);

        $firstRun = $service->dispatchAbsenceNotifications(
            institutionId: $this->institution->id,
            fromDate: '2026-11-01',
            toDate: '2026-12-01',
        );

        $this->assertSame(1, $firstRun['records_processed']);
        $this->assertSame(1, $firstRun['guardians_notified']);

        Notification::assertSentTo($this->parentUser, ParentAbsenceNotification::class);
        Notification::assertCount(1);

        $absentRecord = AttendanceRecord::where('session_id', $this->sessionA1->id)
            ->where('student_id', $this->studentOne->id)
            ->firstOrFail();

        $this->assertNotNull($absentRecord->absence_notified_at);

        // Second run must send 0 duplicate alerts
        $secondRun = $service->dispatchAbsenceNotifications(
            institutionId: $this->institution->id,
            fromDate: '2026-11-01',
            toDate: '2026-12-01',
        );

        $this->assertSame(0, $secondRun['records_processed']);
        $this->assertSame(0, $secondRun['guardians_notified']);
        Notification::assertCount(1);
    }

    public function test_artisan_command_and_livewire_trigger_dispatch_absence_alerts(): void
    {
        Notification::fake();

        // Mark Carl absent today (2026-12-01) and link a guardian to Carl
        $carlParent = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Gauss Parent',
            'email' => 'parent.gauss@apex.edu',
            'status' => 'active',
        ]);
        $carlParent->assignRole(RoleName::Parent->value);

        $carlGuardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $carlParent->id,
            'relationship' => 'Father',
        ]);
        $this->studentThree->guardians()->attach($carlGuardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Father',
            'is_primary' => true,
        ]);

        AttendanceRecord::where('session_id', $this->sessionB1->id)
            ->where('student_id', $this->studentThree->id)
            ->update(['status' => AttendanceStatus::Absent->value]);

        // Trigger via Livewire as Teacher A -> ONLY Ada (classA) should be notified, NOT Carl (classB)
        Livewire::actingAs($this->teacherA)
            ->test(AttendanceReportManager::class)
            ->call('sendAbsenceNotifications');

        Notification::assertSentTo($this->parentUser, ParentAbsenceNotification::class);
        Notification::assertNotSentTo($carlParent, ParentAbsenceNotification::class);

        // Now run Artisan command for the whole institution -> Carl's parent gets notified, Ada's parent is skipped
        $this->artisan('attendance:send-absence-notifications', [
            '--date' => '2026-12-01',
            '--institution' => $this->institution->id,
        ])->assertSuccessful();

        Notification::assertSentTo($carlParent, ParentAbsenceNotification::class);
        Notification::assertCount(2);
    }

    public function test_livewire_drilldown_switches_from_student_or_class_to_date_logs(): void
    {
        Livewire::actingAs($this->admin)
            ->test(AttendanceReportManager::class)
            ->set('fromDate', '2026-11-01')
            ->call('inspectStudentLogs', $this->studentOne->id)
            ->assertSet('reportMode', 'date')
            ->assertSet('studentId', $this->studentOne->id)
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Alan Turing');
    }
}
