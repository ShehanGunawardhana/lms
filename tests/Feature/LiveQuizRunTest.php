<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\LiveQuizRunState;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Events\LiveQuizLobbyOpened;
use App\Events\LiveQuizQuestionChanged;
use App\Events\LiveQuizStarted;
use App\Events\LiveQuizStopped;
use App\Events\LiveQuizTimerUpdated;
use App\Livewire\Teacher\LiveQuizConsole;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\LiveQuizRun;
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
use App\Services\LiveQuizRunService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class LiveQuizRunTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $otherAdmin;

    private User $teacher;

    private User $otherTeacher;

    private User $studentUser;

    private User $outsiderStudentUser;

    private Student $student;

    private Student $outsiderStudent;

    private SchoolClass $physicsClass;

    private ClassSession $session;

    private Quiz $liveQuiz;

    private Question $questionOne;

    private QuestionOption $q1CorrectOption;

    private Question $questionTwo;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 13:00:00', 'UTC'));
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

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Academic Admin',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->otherAdmin = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Admin',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherAdmin->assignRole(RoleName::Admin->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dr. Feynman',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->otherTeacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Other',
            'status' => 'active',
        ]);
        $this->otherTeacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Lovelace',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->outsiderStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Unenrolled Student',
            'status' => 'active',
        ]);
        $this->outsiderStudentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00201',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->outsiderStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->outsiderStudentUser->id,
            'student_code' => 'ASI-26-00202',
            'first_name' => 'Bob',
            'last_name' => 'Outsider',
            'dob' => '2007-05-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics Live Group',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        $this->session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Kinematics Live Drill',
            'date' => '2026-12-03',
            'starts_at' => '13:00',
            'ends_at' => '15:00',
            'status' => 'scheduled',
        ]);

        $this->questionOne = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::SingleChoice,
            'title' => 'SI Unit of Force',
            'question_text' => 'What is the SI unit of force?',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);

        $this->q1CorrectOption = QuestionOption::create([
            'question_id' => $this->questionOne->id,
            'option_text' => 'Newton',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $this->questionOne->id,
            'option_text' => 'Joule',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $this->questionTwo = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::TrueFalse,
            'title' => 'Scalar vs Vector',
            'question_text' => 'Velocity is a vector quantity.',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);
        QuestionOption::create([
            'question_id' => $this->questionTwo->id,
            'option_text' => 'True',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $this->questionTwo->id,
            'option_text' => 'False',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $this->liveQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'class_session_id' => $this->session->id,
            'title' => 'Kinematics Rapid MCQ',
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
            'question_id' => $this->questionOne->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        QuizQuestion::create([
            'quiz_id' => $this->liveQuiz->id,
            'question_id' => $this->questionTwo->id,
            'order_position' => 2,
            'marks' => 5.0,
        ]);
    }

    public function test_route_rbac_allows_owner_teacher_and_admin_only(): void
    {
        $this->actingAs($this->teacher)
            ->get(route('teacher.quizzes.live', $this->liveQuiz->id))
            ->assertOk()
            ->assertSee('Live Classroom Console')
            ->assertSee('Kinematics Rapid MCQ');

        $this->actingAs($this->admin)
            ->get(route('teacher.quizzes.live', $this->liveQuiz->id))
            ->assertOk();

        $this->actingAs($this->otherTeacher)
            ->get(route('teacher.quizzes.live', $this->liveQuiz->id))
            ->assertForbidden();

        $this->actingAs($this->otherAdmin)
            ->get(route('teacher.quizzes.live', $this->liveQuiz->id))
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->get(route('teacher.quizzes.live', $this->liveQuiz->id))
            ->assertForbidden();
    }

    public function test_live_quiz_run_lifecycle_dispatches_reverb_events_and_manages_timer(): void
    {
        Event::fake([
            LiveQuizLobbyOpened::class,
            LiveQuizStarted::class,
            LiveQuizQuestionChanged::class,
            LiveQuizTimerUpdated::class,
            LiveQuizStopped::class,
        ]);

        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);

        $lobby = $service->openLobby($this->liveQuiz, $this->teacher, $this->session, 300, true);

        $this->assertSame(LiveQuizRunState::Lobby, $lobby->state);
        $this->assertSame(300, $lobby->remainingSeconds());
        $this->assertSame(6, strlen($lobby->join_code));
        $this->assertTrue($lobby->require_checkin);

        Event::assertDispatched(LiveQuizLobbyOpened::class, function (LiveQuizLobbyOpened $e) use ($lobby): bool {
            $channels = array_map(fn ($ch) => $ch->name, $e->broadcastOn());

            return $e->run->id === $lobby->id
                && $e->broadcastAs() === 'live-quiz.lobby_opened'
                && in_array('private-live-quiz.'.$lobby->id, $channels, true)
                && in_array('private-class-session.'.$this->session->id.'.live-quiz', $channels, true);
        });

        // Cannot open a duplicate concurrent active run on same quiz
        $this->expectException(\InvalidArgumentException::class);
        try {
            $service->openLobby($this->liveQuiz, $this->teacher, $this->session);
        } finally {
            // Continue lifecycle assertions after expected duplicate rejection check
        }
    }

    public function test_live_timer_countdown_extension_question_sync_and_expiration_auto_close(): void
    {
        Event::fake([
            LiveQuizLobbyOpened::class,
            LiveQuizStarted::class,
            LiveQuizQuestionChanged::class,
            LiveQuizTimerUpdated::class,
            LiveQuizStopped::class,
        ]);

        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);

        $lobby = $service->openLobby($this->liveQuiz, $this->teacher, $this->session, 120, true);
        $started = $service->startRun($lobby, $this->teacher);

        $this->assertSame(LiveQuizRunState::Running, $started->state);
        $this->assertSame(120, $started->remainingSeconds());

        Event::assertDispatched(LiveQuizStarted::class, function (LiveQuizStarted $e) use ($started): bool {
            $payload = $e->broadcastWith();

            return $e->run->id === $started->id
                && $payload['state'] === 'running'
                && $payload['remaining_seconds'] === 120;
        });

        // Advance clock by 30 seconds -> 90 seconds left
        Carbon::setTestNow(now()->addSeconds(30));
        $this->assertSame(90, $started->fresh()?->remainingSeconds());

        // Advance active question to #2
        $paced = $service->setCurrentQuestion($started, $this->teacher, 2);
        $this->assertSame(2, $paced->current_question);
        Event::assertDispatched(LiveQuizQuestionChanged::class, function (LiveQuizQuestionChanged $e): bool {
            return $e->run->current_question === 2 && $e->totalQuestions === 2;
        });

        // Extend timer by +60s -> 150 seconds left
        $extended = $service->extendTimer($paced, $this->teacher, 60);
        $this->assertSame(180, $extended->duration_seconds);
        $this->assertSame(150, $extended->remainingSeconds());
        Event::assertDispatched(LiveQuizTimerUpdated::class, function (LiveQuizTimerUpdated $e): bool {
            return $e->addedSeconds === 60 && $e->broadcastWith()['remaining_seconds'] === 150;
        });

        // Simulate an in-progress student attempt during the live run
        $attempt = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $this->liveQuiz->id,
            'live_quiz_run_id' => $extended->id,
            'user_id' => $this->studentUser->id,
            'student_id' => $this->student->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::InProgress,
            'started_at' => now(),
            'total_marks' => 10.0,
        ]);

        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $this->questionOne->id,
            'selected_option_id' => $this->q1CorrectOption->id,
        ]);

        // Move clock past ends_at -> syncExpiration automatically closes run & grades in-progress attempts as TimedOut
        Carbon::setTestNow(now()->addSeconds(160));
        $this->assertTrue($extended->fresh()?->isExpired() ?? false);

        $closed = $service->syncExpiration($extended);
        $this->assertSame(LiveQuizRunState::Closed, $closed->state);
        $this->assertSame(0, $closed->remainingSeconds());

        $gradedAttempt = $attempt->fresh();
        $this->assertNotNull($gradedAttempt);
        $this->assertSame(QuizAttemptStatus::TimedOut, $gradedAttempt->status);
        $this->assertSame(5.0, $gradedAttempt->score);

        Event::assertDispatched(LiveQuizStopped::class, fn (LiveQuizStopped $e): bool => $e->reason === 'timer_expired');
    }

    public function test_checkin_eligibility_helper_and_broadcast_channel_authorization(): void
    {
        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);
        $run = $service->openLobby($this->liveQuiz, $this->teacher, $this->session, 300, true);

        // Before check-in, student fails check-in requirement when require_checkin = true
        $this->assertFalse($service->isStudentCheckedInForRun($run, $this->student));

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->session->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now(),
            'scanned_by' => $this->teacher->id,
            'method' => 'qr',
        ]);

        $this->assertTrue($service->isStudentCheckedInForRun($run, $this->student));

        // Broadcast channel authorization callbacks
        $channels = Broadcast::getChannels();
        $liveRunCallback = $channels['live-quiz.{runId}'];
        $sessionCallback = $channels['class-session.{sessionId}.live-quiz'];

        $this->assertTrue($liveRunCallback($this->teacher, $run->id));
        $this->assertTrue($liveRunCallback($this->studentUser, $run->id));
        $this->assertFalse($liveRunCallback($this->outsiderStudentUser, $run->id));
        $this->assertFalse($liveRunCallback($this->otherAdmin, $run->id));

        $this->assertTrue($sessionCallback($this->teacher, $this->session->id));
        $this->assertTrue($sessionCallback($this->studentUser, $this->session->id));
        $this->assertFalse($sessionCallback($this->outsiderStudentUser, $this->session->id));
        $this->assertFalse($sessionCallback($this->otherAdmin, $this->session->id));
    }

    public function test_live_quiz_console_livewire_workflow_controls_lobby_start_pacing_extend_and_stop(): void
    {
        $component = Livewire::actingAs($this->teacher)
            ->test(LiveQuizConsole::class, ['quiz' => $this->liveQuiz->id])
            ->assertSee('Configure Live Quiz Run')
            ->set('durationMinutes', 3)
            ->call('openLobby')
            ->assertSee('Lobby Open')
            ->assertSee('Start Live Quiz')
            ->call('startRun')
            ->assertSee('Live Running')
            ->assertSee('What is the SI unit of force?')
            ->call('nextQuestion')
            ->assertSee('Velocity is a vector quantity.')
            ->call('extendTimer', 60)
            ->call('stopRun')
            ->assertSee('Closed');

        $run = LiveQuizRun::where('quiz_id', $this->liveQuiz->id)->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame(LiveQuizRunState::Closed, $run->state);
        $this->assertSame(240, $run->duration_seconds); // 3m (180s) + 60s extension
        $this->assertSame(2, $run->current_question);
        $this->assertSame($this->teacher->id, $run->ended_by);

        $component->call('startNewRunSetup')
            ->assertSee('Configure Live Quiz Run')
            ->call('startImmediately')
            ->assertSee('Live Running');

        $this->assertSame(2, LiveQuizRun::where('quiz_id', $this->liveQuiz->id)->count());
    }
}
