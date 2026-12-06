<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\ReprintRequestStatus;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\ReprintRequest;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\RoleDashboardAnalyticsService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDashboardsChartJsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $foreignInstitution;

    private User $admin;

    private User $teacher;

    private User $parentUser;

    private User $studentUser;

    private User $cashier;

    private User $printingStaff;

    private User $attendanceMarshal;

    private Student $student;

    private SchoolClass $physicsClass;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Cambridge Science Hub',
            'slug' => 'cambridge-hub',
            'code' => 'CSH',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->foreignInstitution = Institution::create([
            'name' => 'Foreign Institute',
            'slug' => 'foreign-inst',
            'code' => 'FRG',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        app(InstitutionContext::class)->set($this->institution);

        $this->admin = $this->makeUser('Admin', 'admin@csh.edu', RoleName::Admin, true);
        $this->teacher = $this->makeUser('Prof. Curie', 'curie@csh.edu', RoleName::Teacher, false);
        $this->parentUser = $this->makeUser('Mrs. Curie', 'parent@csh.edu', RoleName::Parent, false);
        $this->studentUser = $this->makeUser('Marie Student', 'marie@csh.edu', RoleName::Student, false);
        $this->cashier = $this->makeUser('Cashier Desk', 'cashier@csh.edu', RoleName::Cashier, true);
        $this->printingStaff = $this->makeUser('Print Desk', 'print@csh.edu', RoleName::PrintingStaff, false);
        $this->attendanceMarshal = $this->makeUser('Gate Marshal', 'marshal@csh.edu', RoleName::AttendanceMarshal, true);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Quantum Mechanics',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 5000,
            'capacity' => 40,
            'status' => 'active',
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'CSH-26-0001',
            'first_name' => 'Marie',
            'last_name' => 'Curie',
            'dob' => '2007-07-04',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->student->classes()->attach($this->physicsClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'mother',
        ]);
        $guardian->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'date' => now()->toDateString(),
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $session->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now(),
            'scanned_by' => $this->attendanceMarshal->id,
            'method' => AttendanceMethod::Qr,
        ]);

        ScanLog::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'session_id' => $session->id,
            'result' => ScanResult::Ok,
            'station' => 'Gate 1',
            'scanned_by' => $this->attendanceMarshal->id,
        ]);

        Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => now()->startOfMonth()->toDateString(),
            'base_amount' => 5000,
            'discount_amount' => 0,
            'amount' => 5000,
            'status' => PaymentStatus::Paid,
            'submitted_by' => $this->studentUser->id,
            'submitted_at' => now()->subHour(),
            'reviewed_by' => $this->cashier->id,
            'reviewed_at' => now(),
        ]);

        $material = LearningMaterial::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'uploaded_by' => $this->teacher->id,
            'title' => 'Lecture Notes Ch 1',
            'kind' => 'note',
            'month' => now()->startOfMonth()->toDateString(),
            'is_printable' => true,
            'is_published' => true,
        ]);

        $printRecord = PrintRecord::create([
            'institution_id' => $this->institution->id,
            'material_id' => $material->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => now()->startOfMonth()->toDateString(),
            'printed_by' => $this->printingStaff->id,
            'printed_at' => now(),
            'copies' => 2,
        ]);

        ReprintRequest::create([
            'institution_id' => $this->institution->id,
            'print_record_id' => $printRecord->id,
            'reason' => 'Lost handout copy',
            'status' => ReprintRequestStatus::Pending,
            'requested_by' => $this->printingStaff->id,
        ]);

        $quiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->teacher->id,
            'title' => 'Wave Optics Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
            'time_limit_minutes' => 15,
        ]);

        QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->studentUser->id,
            'student_id' => $this->student->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(20),
            'completed_at' => now()->subMinutes(5),
            'score' => 9.0,
            'total_marks' => 10.0,
            'percentage' => 90.0,
            'passed' => true,
            'is_fully_graded' => true,
            'time_spent_seconds' => 400,
        ]);

        // Foreign institution records that must NOT leak into any dashboard analytics
        $foreignStudent = Student::create([
            'institution_id' => $this->foreignInstitution->id,
            'student_code' => 'FRG-26-9999',
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'dob' => '2007-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $foreignClass = SchoolClass::create([
            'institution_id' => $this->foreignInstitution->id,
            'title' => 'Foreign Secret Seminar',
            'subject' => 'Secret',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 99999,
            'capacity' => 10,
            'status' => 'active',
        ]);

        Payment::create([
            'institution_id' => $this->foreignInstitution->id,
            'student_id' => $foreignStudent->id,
            'class_id' => $foreignClass->id,
            'month' => now()->startOfMonth()->toDateString(),
            'base_amount' => 99999,
            'discount_amount' => 0,
            'amount' => 99999,
            'status' => PaymentStatus::Paid,
            'reviewed_at' => now(),
        ]);
    }

    private function makeUser(string $name, string $email, RoleName $role, bool $with2Fa): User
    {
        $user = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
            'two_factor_secret' => $with2Fa ? 'secret123' : null,
            'two_factor_confirmed_at' => $with2Fa ? now() : null,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    public function test_all_seven_role_dashboards_render_chartjs_canvases_with_real_data(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="admin-attendance-trend"', false)
            ->assertSee('data-chart-id="admin-monthly-revenue"', false)
            ->assertSee('100.0%');

        $this->actingAs($this->teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="teacher-class-enrollments"', false)
            ->assertSee('data-chart-id="teacher-grading-pipeline"', false)
            ->assertSee('Quantum Mechanics');

        $this->actingAs($this->parentUser)
            ->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="parent-child-attendance"', false)
            ->assertSee('data-chart-id="parent-activity-completion"', false)
            ->assertSee('Quantum Mechanics');

        $this->actingAs($this->studentUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="student-attendance-breakdown"', false)
            ->assertSee('data-chart-id="student-quiz-scores"', false)
            ->assertSee('Wave Optics Quiz');

        $this->actingAs($this->cashier)
            ->get(route('cashier.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="cashier-daily-collections"', false)
            ->assertSee('data-chart-id="cashier-slip-statuses"', false);

        $this->actingAs($this->printingStaff)
            ->get(route('printing.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="printing-daily-volume"', false)
            ->assertSee('data-chart-id="printing-reprint-status"', false)
            ->assertSee('Lecture Notes Ch 1 (2x)');

        $this->actingAs($this->attendanceMarshal)
            ->get(route('attendance.dashboard'))
            ->assertOk()
            ->assertSee('data-chart-id="attendance-scan-results"', false)
            ->assertSee('data-chart-id="attendance-status-mix"', false);
    }

    public function test_role_dashboard_analytics_enforces_strict_multi_institution_isolation(): void
    {
        /** @var RoleDashboardAnalyticsService $service */
        $service = app(RoleDashboardAnalyticsService::class);

        $adminAnalytics = $service->getAdminAnalytics($this->institution->id);
        $this->assertSame(1, $adminAnalytics['kpis']['total_students']);
        $this->assertSame(1, $adminAnalytics['kpis']['active_classes']);
        $this->assertSame('100.0%', $adminAnalytics['kpis']['attendance_today_rate']);

        // Monthly revenue chart must reflect only $institution (5,000), never foreign (99,999)
        $revenueSeries = $adminAnalytics['charts']['monthly_revenue']['datasets'][0]['data'];
        $this->assertSame(5000.0, (float) end($revenueSeries));

        $cashierCharts = $service->getCashierAnalytics($this->institution->id);
        $dailyCollections = $cashierCharts['daily_collections']['datasets'][0]['data'];
        $this->assertSame(5000.0, (float) end($dailyCollections));
    }
}
