<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\FreeCardManager;
use App\Livewire\Admin\ReportsHub;
use App\Livewire\Teacher\QuizAnalytics;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PortalReportsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $superAdmin;

    private User $admin;

    private User $adminNo2Fa;

    private User $cashier;

    private User $teacher;

    private User $studentUser;

    private User $parentUser;

    private User $printingStaff;

    private User $attendanceMarshal;

    private Student $studentAlpha;

    private Student $studentBeta;

    private Student $foreignStudent;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    private Assignment $physicsAssignment;

    private Quiz $physicsQuiz;

    private FreeCard $activeFullCard;

    private FreeCard $reviewDueHalfCard;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Horizon Science Academy',
            'slug' => 'horizon-science',
            'code' => 'HSA',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->otherInstitution = Institution::create([
            'name' => 'Foreign Institute',
            'slug' => 'foreign-institute',
            'code' => 'FOR',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        app(InstitutionContext::class)->set($this->institution);

        $this->superAdmin = $this->makeUser('Super Admin', 'super@horizon.edu', RoleName::SuperAdmin, true);
        $this->admin = $this->makeUser('Portal Admin', 'admin@horizon.edu', RoleName::Admin, true);
        $this->adminNo2Fa = $this->makeUser('Admin Pending 2FA', 'admin2fa@horizon.edu', RoleName::Admin, false);
        $this->cashier = $this->makeUser('Finance Cashier', 'cashier@horizon.edu', RoleName::Cashier, true);
        $this->teacher = $this->makeUser('Prof. Newton', 'teacher@horizon.edu', RoleName::Teacher, true);
        $this->studentUser = $this->makeUser('Ada Lovelace', 'ada@horizon.edu', RoleName::Student, true);
        $studentBetaUser = $this->makeUser('Grace Hopper', 'grace@horizon.edu', RoleName::Student, true);
        $this->parentUser = $this->makeUser('Parent User', 'parent@horizon.edu', RoleName::Parent, true);
        $this->printingStaff = $this->makeUser('Print Operator', 'print@horizon.edu', RoleName::PrintingStaff, true);
        $this->attendanceMarshal = $this->makeUser('Gate Marshal', 'marshal@horizon.edu', RoleName::AttendanceMarshal, true);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Applied Mechanics',
            'subject' => 'Physics',
            'room' => 'Lab A',
            'fee_amount' => 5000,
        ]);

        $this->mathClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Linear Algebra',
            'subject' => 'Mathematics',
            'room' => 'Hall 2',
            'fee_amount' => 4000,
        ]);

        $this->studentAlpha = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'HSA-26-0001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-05-15',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->studentBeta = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $studentBetaUser->id,
            'student_code' => 'HSA-26-0002',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2006-08-20',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        foreach ([$this->studentAlpha, $this->studentBeta] as $student) {
            $student->classes()->attach($this->physicsClass->id, [
                'institution_id' => $this->institution->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'admin',
                'enrolled_at' => now(),
            ]);
        }

        // Assignment + one graded submission (Ada), one missing (Grace)
        $this->physicsAssignment = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->teacher->id,
            'title' => 'Kinematics Worksheet 1',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 10,
            'deadline' => now()->addDays(2),
            'allow_late' => true,
            'resubmission_limit' => 2,
            'total_marks' => 100,
        ]);

        AssignmentSubmission::create([
            'institution_id' => $this->institution->id,
            'assignment_id' => $this->physicsAssignment->id,
            'student_id' => $this->studentAlpha->id,
            'submitted_by' => $this->studentUser->id,
            'status' => AssignmentSubmissionStatus::Graded,
            'version' => 1,
            'is_late' => false,
            'submitted_at' => now()->subHour(),
            'reviewed_at' => now(),
            'reviewed_by' => $this->teacher->id,
            'marks' => 92,
        ]);

        // Quiz + Question Difficulty + Attempts
        $this->physicsQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->teacher->id,
            'title' => 'Newtonian Laws Checkpoint',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'pass_percentage' => 60.0,
            'total_marks' => 10.0,
            'time_limit_minutes' => 20,
        ]);

        $question = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Second Law Formula',
            'type' => QuestionType::SingleChoice,
            'difficulty' => QuestionDifficulty::Medium,
            'question_text' => 'What is F equal to?',
            'default_marks' => 10.0,
        ]);

        $optCorrect = QuestionOption::create([
            'question_id' => $question->id,
            'option_text' => 'm * a',
            'is_correct' => true,
            'order_position' => 1,
        ]);

        QuizQuestion::create([
            'quiz_id' => $this->physicsQuiz->id,
            'question_id' => $question->id,
            'order_position' => 1,
            'marks' => 10.0,
        ]);

        $attempt = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $this->physicsQuiz->id,
            'user_id' => $this->studentUser->id,
            'student_id' => $this->studentAlpha->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(15),
            'completed_at' => now()->subMinutes(5),
            'score' => 10.0,
            'total_marks' => 10.0,
            'percentage' => 100.0,
            'passed' => true,
            'is_fully_graded' => true,
            'time_spent_seconds' => 600,
        ]);

        QuizAttemptAnswer::create([
            'institution_id' => $this->institution->id,
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'selected_option_ids' => [$optCorrect->id],
            'is_correct' => true,
            'marks_earned' => 10.0,
            'is_graded' => true,
        ]);

        // Free cards (active full + review-due half)
        $this->activeFullCard = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentAlpha->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Full,
            'status' => FreeCardStatus::Active,
            'reason' => 'National Olympiad Winner',
            'granted_by' => $this->admin->id,
            'starts_on' => now()->subMonth()->toDateString(),
            'review_on' => now()->addMonths(2)->toDateString(),
        ]);

        $this->reviewDueHalfCard = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentBeta->id,
            'class_id' => $this->mathClass->id,
            'type' => FreeCardType::Half,
            'status' => FreeCardStatus::Active,
            'reason' => 'Financial Hardship Support',
            'granted_by' => $this->admin->id,
            'starts_on' => now()->subMonths(2)->toDateString(),
            'review_on' => now()->addDays(5)->toDateString(),
        ]);

        // Foreign institution records that must NEVER leak
        $foreignUser = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Foreign Student',
            'email' => 'foreign@other.edu',
            'status' => 'active',
        ]);
        $foreignClass = SchoolClass::create([
            'institution_id' => $this->otherInstitution->id,
            'teacher_id' => $foreignUser->id,
            'title' => 'Foreign Secret Class',
            'subject' => 'Other',
            'fee_amount' => 1000,
        ]);
        $this->foreignStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'user_id' => $foreignUser->id,
            'student_code' => 'FOR-26-9999',
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'dob' => '2005-01-10',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $foreignUser->id,
            'registered_at' => now(),
        ]);
        $this->foreignStudent->classes()->attach($foreignClass->id, [
            'institution_id' => $this->otherInstitution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);
        Assignment::create([
            'institution_id' => $this->otherInstitution->id,
            'class_id' => $foreignClass->id,
            'created_by' => $foreignUser->id,
            'title' => 'Foreign Leak Assignment',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 5,
            'deadline' => now()->addDay(),
            'allow_late' => false,
            'resubmission_limit' => 1,
            'total_marks' => 50,
        ]);
        Quiz::create([
            'institution_id' => $this->otherInstitution->id,
            'class_id' => $foreignClass->id,
            'created_by' => $foreignUser->id,
            'title' => 'Foreign Leak Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::Never,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
            'time_limit_minutes' => 10,
        ]);
        FreeCard::create([
            'institution_id' => $this->otherInstitution->id,
            'student_id' => $this->foreignStudent->id,
            'class_id' => $foreignClass->id,
            'type' => FreeCardType::Full,
            'status' => FreeCardStatus::Active,
            'reason' => 'Foreign Leak Waiver',
            'granted_by' => $foreignUser->id,
            'starts_on' => now()->subDay()->toDateString(),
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

    public function test_reports_hub_enforces_rbac_two_factor_and_institution_isolation(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.reports'))
            ->assertOk()
            ->assertSee('Reports &amp; Exports Center', false)
            ->assertSee('Kinematics Worksheet 1')
            ->assertDontSee('Foreign Leak Assignment');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.reports'))
            ->assertOk();

        $this->actingAs($this->cashier)
            ->get(route('admin.reports'))
            ->assertOk();

        // Admin without confirmed 2FA is redirected to 2FA setup
        $this->actingAs($this->adminNo2Fa)
            ->get(route('admin.reports'))
            ->assertRedirect();

        // Roles without reports.view permission are blocked
        foreach ([$this->teacher, $this->studentUser, $this->parentUser, $this->printingStaff, $this->attendanceMarshal] as $blocked) {
            $this->actingAs($blocked)
                ->get(route('admin.reports'))
                ->assertForbidden();
        }
    }

    public function test_assignment_completion_report_filters_and_exports_csv_xlsx_pdf(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(ReportsHub::class)
            ->assertSet('activeReport', 'assignments')
            ->assertSee('Ada Lovelace')
            ->assertSee('Grace Hopper')
            ->assertDontSee('Foreign Leak Assignment')
            ->set('assignmentStatus', 'graded')
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Grace Hopper')
            ->set('assignmentStatus', 'not_submitted')
            ->assertSee('Grace Hopper')
            ->assertDontSee('Ada Lovelace')
            ->set('assignmentStatus', 'all')
            ->set('search', 'Ada')
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Grace Hopper');

        $component->call('exportCsv')->assertFileDownloaded();
        $component->call('exportXlsx')->assertFileDownloaded();
        $component->call('exportPdf')->assertFileDownloaded();
    }

    public function test_quiz_reports_and_quiz_analytics_support_modes_filters_and_csv_xlsx_pdf(): void
    {
        $hub = Livewire::actingAs($this->admin)
            ->test(ReportsHub::class)
            ->call('setActiveReport', 'quizzes')
            ->assertSee('Newtonian Laws Checkpoint')
            ->assertDontSee('Foreign Leak Quiz')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();

        $hub->set('quizMode', 'attempts')
            ->assertSee('Ada Lovelace')
            ->assertSee('100.0%')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();

        $hub->set('quizMode', 'difficulty')
            ->assertSee('Medium')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();

        // Teacher QuizAnalytics console also exports CSV, XLSX, and PDF
        Livewire::actingAs($this->teacher)
            ->test(QuizAnalytics::class, ['quiz' => $this->physicsQuiz])
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();
    }

    public function test_free_card_list_filters_and_exports_work_in_both_hub_and_manager(): void
    {
        $hub = Livewire::actingAs($this->admin)
            ->test(ReportsHub::class)
            ->call('setActiveReport', 'free_cards')
            ->assertSee('National Olympiad Winner')
            ->assertSee('Financial Hardship Support')
            ->assertDontSee('Foreign Leak Waiver')
            ->set('freeCardType', 'half')
            ->assertSee('Financial Hardship Support')
            ->assertDontSee('National Olympiad Winner')
            ->set('freeCardType', 'all')
            ->set('onlyReviewDue', true)
            ->assertSee('Grace Hopper')
            ->assertDontSee('Ada Lovelace');

        $hub->call('exportCsv')->assertFileDownloaded();
        $hub->call('exportXlsx')->assertFileDownloaded();
        $hub->call('exportPdf')->assertFileDownloaded();

        $manager = Livewire::actingAs($this->admin)
            ->test(FreeCardManager::class)
            ->set('typeFilter', 'full')
            ->assertSee('National Olympiad Winner')
            ->assertDontSee('Financial Hardship Support');

        $manager->call('exportCsv')->assertFileDownloaded();
        $manager->call('exportXlsx')->assertFileDownloaded();
        $manager->call('exportPdf')->assertFileDownloaded();
    }

    public function test_attendance_fee_collection_and_daily_print_quick_exports_download_csv_xlsx_pdf(): void
    {
        $hub = Livewire::actingAs($this->admin)
            ->test(ReportsHub::class);

        $hub->call('setActiveReport', 'attendance')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();

        $hub->call('setActiveReport', 'fees')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();

        $hub->call('setActiveReport', 'printing')
            ->call('exportCsv')->assertFileDownloaded()
            ->call('exportXlsx')->assertFileDownloaded()
            ->call('exportPdf')->assertFileDownloaded();
    }
}
