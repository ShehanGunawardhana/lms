<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Student\LiveQuizRunner;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LiveQuizRunService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudentLiveQuizAnsweringTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $teacher;

    private User $checkedInStudentUser;

    private User $absentStudentUser;

    private User $unenrolledStudentUser;

    private User $otherInstitutionStudentUser;

    private Student $checkedInStudent;

    private Student $absentStudent;

    private Student $unenrolledStudent;

    private Student $otherInstitutionStudent;

    private SchoolClass $physicsClass;

    private ClassSession $session;

    private Quiz $liveQuiz;

    private QuestionOption $q1CorrectOption;

    private QuestionOption $q2TrueOption;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 14:00:00', 'UTC'));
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

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dr. Feynman',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->checkedInStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Lovelace',
            'status' => 'active',
        ]);
        $this->checkedInStudentUser->assignRole(RoleName::Student->value);

        $this->absentStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Alan Turing',
            'status' => 'active',
        ]);
        $this->absentStudentUser->assignRole(RoleName::Student->value);

        $this->unenrolledStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Grace Hopper',
            'status' => 'active',
        ]);
        $this->unenrolledStudentUser->assignRole(RoleName::Student->value);

        $this->otherInstitutionStudentUser = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Foreign Student',
            'status' => 'active',
        ]);
        $this->otherInstitutionStudentUser->assignRole(RoleName::Student->value);

        $this->checkedInStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->checkedInStudentUser->id,
            'student_code' => 'ASI-26-00301',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->absentStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->absentStudentUser->id,
            'student_code' => 'ASI-26-00302',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->unenrolledStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->unenrolledStudentUser->id,
            'student_code' => 'ASI-26-00303',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-08-19',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->otherInstitutionStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'user_id' => $this->otherInstitutionStudentUser->id,
            'student_code' => 'HOR-26-00304',
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'dob' => '2007-02-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics Live MCQ',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        foreach ([$this->checkedInStudent, $this->absentStudent] as $enrolledStudent) {
            Enrollment::create([
                'institution_id' => $this->institution->id,
                'student_id' => $enrolledStudent->id,
                'class_id' => $this->physicsClass->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'manual',
                'enrolled_at' => '2026-10-01 00:00:00',
            ]);
        }

        $this->session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Dynamics Live Quiz Session',
            'date' => '2026-12-03',
            'starts_at' => '14:00',
            'ends_at' => '16:00',
            'status' => 'scheduled',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->session->id,
            'student_id' => $this->checkedInStudent->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now()->subMinutes(5),
            'scanned_by' => $this->teacher->id,
            'method' => 'qr',
        ]);

        $q1 = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::SingleChoice,
            'title' => 'Acceleration Unit',
            'question_text' => 'Which unit measures acceleration?',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);

        $this->q1CorrectOption = QuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'm/s^2',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'kg*m',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $q2 = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::TrueFalse,
            'title' => 'Inertia Statement',
            'question_text' => 'Mass is a measure of inertia.',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);

        $this->q2TrueOption = QuestionOption::create([
            'question_id' => $q2->id,
            'option_text' => 'True',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $q2->id,
            'option_text' => 'False',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $this->liveQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'class_session_id' => $this->session->id,
            'title' => 'Dynamics Quick Check',
            'mode' => QuizMode::Live,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 5,
            'max_attempts' => 1,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        QuizQuestion::create([
            'quiz_id' => $this->liveQuiz->id,
            'question_id' => $q1->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);
        QuizQuestion::create([
            'quiz_id' => $this->liveQuiz->id,
            'question_id' => $q2->id,
            'order_position' => 2,
            'marks' => 5.0,
        ]);
    }

    public function test_route_rbac_restricts_live_quiz_room_to_students_only(): void
    {
        $this->actingAs($this->checkedInStudentUser)
            ->get(route('student.live-quiz'))
            ->assertOk()
            ->assertSee('In-Class Live Quiz');

        $this->actingAs($this->teacher)
            ->get(route('student.live-quiz'))
            ->assertForbidden();
    }

    public function test_checkin_restriction_blocks_unchecked_in_and_unenrolled_students_when_enabled(): void
    {
        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);
        $run = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 300, true);

        // Absent enrolled student is blocked when require_checkin = true
        Livewire::actingAs($this->absentStudentUser)
            ->test(LiveQuizRunner::class, ['run' => $run->id])
            ->assertSee('Entry Restricted')
            ->assertSee('Attendance check-in required')
            ->assertDontSee('Which unit measures acceleration?');

        $this->assertSame(0, QuizAttempt::where('student_id', $this->absentStudent->id)->count());

        // Unenrolled student is always blocked even if entering join code directly
        Livewire::actingAs($this->unenrolledStudentUser)
            ->test(LiveQuizRunner::class)
            ->set('joinCodeInput', $run->join_code)
            ->call('joinByCode')
            ->assertSee('Entry Restricted')
            ->assertSee('actively enrolled')
            ->assertDontSee('Which unit measures acceleration?');

        // Once lecturer closes & opens an unrestricted run (require_checkin = false), absent enrolled student CAN answer
        $service->stopRun($run, $this->teacher);
        $openRun = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 300, false);

        Livewire::actingAs($this->absentStudentUser)
            ->test(LiveQuizRunner::class, ['run' => $openRun->id])
            ->assertSee('Which unit measures acceleration?')
            ->call('selectSingleOption', $this->q1CorrectOption->id)
            ->call('submitAttempt')
            ->assertSee('Your Live Quiz Score')
            ->assertSee('50.0%');
    }

    public function test_checked_in_student_waits_in_lobby_then_answers_and_sees_instant_auto_marked_score(): void
    {
        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);
        $lobby = $service->openLobby($this->liveQuiz, $this->teacher, $this->session, 240, true);

        // Checked-in student joins via classroom code while in Lobby
        $studentComponent = Livewire::actingAs($this->checkedInStudentUser)
            ->test(LiveQuizRunner::class)
            ->assertSee('Dynamics Quick Check')
            ->assertSee('Checked In')
            ->set('joinCodeInput', strtolower($lobby->join_code))
            ->call('joinByCode')
            ->assertSee('Waiting for Lecturer to Start')
            ->assertDontSee('Which unit measures acceleration?');

        // Lecturer starts live quiz -> student syncs and sees Question 1 immediately
        $service->startRun($lobby, $this->teacher);

        $studentComponent->call('syncRunState')
            ->assertSee('Which unit measures acceleration?')
            ->call('selectSingleOption', $this->q1CorrectOption->id)
            ->call('nextQuestion')
            ->assertSee('Mass is a measure of inertia.')
            ->call('selectSingleOption', $this->q2TrueOption->id)
            ->call('submitAttempt')
            ->assertSee('Your Live Quiz Score')
            ->assertSee('10.0 / 10.0')
            ->assertSee('100.0%')
            ->assertSee('Passed');

        $attempt = QuizAttempt::where('live_quiz_run_id', $lobby->id)
            ->where('student_id', $this->checkedInStudent->id)
            ->first();
        $this->assertNotNull($attempt);
        $this->assertSame(QuizAttemptStatus::Completed, $attempt->status);
        $this->assertSame(10.0, $attempt->score);
        $this->assertTrue($attempt->passed);
    }

    public function test_lecturer_stopping_run_or_timer_expiration_auto_finalizes_student_screen_and_isolates_tenants(): void
    {
        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);
        $run = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 180, true);

        $component = Livewire::actingAs($this->checkedInStudentUser)
            ->test(LiveQuizRunner::class, ['run' => $run->id])
            ->assertSee('Which unit measures acceleration?')
            ->call('selectSingleOption', $this->q1CorrectOption->id);

        // Cross-institution student cannot discover or resolve Apex Science live run
        app(InstitutionContext::class)->set($this->otherInstitution);
        $this->assertNull($service->findByJoinCode($this->otherInstitution->id, $run->join_code));
        $this->assertCount(0, $service->getStudentActiveRuns($this->otherInstitutionStudent));
        app(InstitutionContext::class)->set($this->institution);

        // Timer expires -> next sync transitions student directly to TimedOut auto-marked results
        Carbon::setTestNow(now()->addSeconds(185));

        $component->call('checkTimerExpiration')
            ->assertSee('Time Ended')
            ->assertSee('5.0 / 10.0')
            ->assertSee('50.0%');

        $attempt = QuizAttempt::where('live_quiz_run_id', $run->id)
            ->where('student_id', $this->checkedInStudent->id)
            ->first();
        $this->assertNotNull($attempt);
        $this->assertSame(QuizAttemptStatus::TimedOut, $attempt->status);
        $this->assertSame(5.0, $attempt->score);
    }
}
