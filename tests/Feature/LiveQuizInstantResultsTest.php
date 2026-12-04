<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Events\LiveQuizSubmissionRecorded;
use App\Livewire\Teacher\LiveQuizConsole;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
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
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class LiveQuizInstantResultsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $teacher;

    private User $otherTeacher;

    private User $adaUser;

    private User $alanUser;

    private User $graceUser;

    private User $charlesUser;

    private Student $studentAda;

    private Student $studentAlan;

    private Student $studentGrace;

    private Student $studentCharles;

    private SchoolClass $physicsClass;

    private ClassSession $session;

    private Quiz $liveQuiz;

    private Question $q1;

    private QuestionOption $q1Correct;

    private QuestionOption $q1Wrong;

    private Question $q2;

    private QuestionOption $q2True;

    private QuestionOption $q2False;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'UTC'));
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

        $this->otherTeacher = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Lecturer',
            'status' => 'active',
        ]);
        $this->otherTeacher->assignRole(RoleName::Teacher->value);

        $this->adaUser = User::factory()->create(['institution_id' => $this->institution->id, 'name' => 'Ada Lovelace', 'status' => 'active']);
        $this->alanUser = User::factory()->create(['institution_id' => $this->institution->id, 'name' => 'Alan Turing', 'status' => 'active']);
        $this->graceUser = User::factory()->create(['institution_id' => $this->institution->id, 'name' => 'Grace Hopper', 'status' => 'active']);
        $this->charlesUser = User::factory()->create(['institution_id' => $this->institution->id, 'name' => 'Charles Babbage', 'status' => 'active']);

        foreach ([$this->adaUser, $this->alanUser, $this->graceUser, $this->charlesUser] as $u) {
            $u->assignRole(RoleName::Student->value);
        }

        $this->studentAda = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->adaUser->id,
            'student_code' => 'ASI-26-00401',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentAlan = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->alanUser->id,
            'student_code' => 'ASI-26-00402',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentGrace = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->graceUser->id,
            'student_code' => 'ASI-26-00403',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-08-19',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentCharles = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->charlesUser->id,
            'student_code' => 'ASI-26-00404',
            'first_name' => 'Charles',
            'last_name' => 'Babbage',
            'dob' => '2007-09-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics Quantum Live',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4500.00,
            'status' => 'active',
        ]);

        foreach ([$this->studentAda, $this->studentAlan, $this->studentGrace, $this->studentCharles] as $student) {
            Enrollment::create([
                'institution_id' => $this->institution->id,
                'student_id' => $student->id,
                'class_id' => $this->physicsClass->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'manual',
                'enrolled_at' => '2026-10-01 00:00:00',
            ]);
        }

        $this->session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Photoelectric Effect Live Drill',
            'date' => '2026-12-04',
            'starts_at' => '10:00',
            'ends_at' => '12:00',
            'status' => 'scheduled',
        ]);

        $this->q1 = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::SingleChoice,
            'title' => 'Photon Energy',
            'question_text' => 'Which constant relates photon energy to frequency?',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);

        $this->q1Correct = QuestionOption::create([
            'question_id' => $this->q1->id,
            'option_text' => 'Planck Constant',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        $this->q1Wrong = QuestionOption::create([
            'question_id' => $this->q1->id,
            'option_text' => 'Boltzmann Constant',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $this->q2 = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::TrueFalse,
            'title' => 'Threshold Frequency',
            'question_text' => 'Electrons are emitted below the threshold frequency.',
            'difficulty' => QuestionDifficulty::Medium,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);
        $this->q2True = QuestionOption::create([
            'question_id' => $this->q2->id,
            'option_text' => 'True',
            'is_correct' => false,
            'order_position' => 1,
        ]);
        $this->q2False = QuestionOption::create([
            'question_id' => $this->q2->id,
            'option_text' => 'False',
            'is_correct' => true,
            'order_position' => 2,
        ]);

        $this->liveQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'class_session_id' => $this->session->id,
            'title' => 'Quantum Optics Speed Check',
            'mode' => QuizMode::Live,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 10,
            'max_attempts' => 1,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        QuizQuestion::create(['quiz_id' => $this->liveQuiz->id, 'question_id' => $this->q1->id, 'order_position' => 1, 'marks' => 5.0]);
        QuizQuestion::create(['quiz_id' => $this->liveQuiz->id, 'question_id' => $this->q2->id, 'order_position' => 2, 'marks' => 5.0]);
    }

    public function test_submission_dispatches_reverb_event_and_computes_accurate_run_leaderboard_and_question_breakdown(): void
    {
        Event::fake([LiveQuizSubmissionRecorded::class]);

        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);

        // Run #1 (earlier run) — ensures historical runs stay isolated from Run #2 metrics
        $oldRun = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 300, false);
        $oldAttempt = $service->startOrResumeStudentAttempt($oldRun, $this->studentAda, $this->adaUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $oldAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Wrong->id]);
        $service->stopRun($oldRun, $this->teacher);

        // Run #2 (active run)
        $run = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 600, false);

        // Ada: 10/10 (100%, Passed)
        $adaAttempt = $service->startOrResumeStudentAttempt($run, $this->studentAda, $this->adaUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $adaAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Correct->id]);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $adaAttempt->id, 'question_id' => $this->q2->id, 'selected_option_id' => $this->q2False->id]);
        Carbon::setTestNow(now()->addSeconds(20));
        $service->submitStudentAttempt($run, $adaAttempt);

        Event::assertDispatched(LiveQuizSubmissionRecorded::class, function (LiveQuizSubmissionRecorded $e) use ($run, $adaAttempt): bool {
            $channels = array_map(fn ($ch) => $ch->name, $e->broadcastOn());

            return $e->run->id === $run->id
                && $e->attempt->id === $adaAttempt->id
                && $e->broadcastAs() === 'live-quiz.submission_recorded'
                && $e->broadcastWith()['score'] === 10.0
                && $e->broadcastWith()['passed'] === true
                && in_array('private-live-quiz.'.$run->id, $channels, true);
        });

        // Alan: 5/10 (50%, Passed)
        $alanAttempt = $service->startOrResumeStudentAttempt($run, $this->studentAlan, $this->alanUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $alanAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Correct->id]);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $alanAttempt->id, 'question_id' => $this->q2->id, 'selected_option_id' => $this->q2True->id]);
        Carbon::setTestNow(now()->addSeconds(15));
        $service->submitStudentAttempt($run, $alanAttempt);

        // Grace: 0/10 (0%, Needs Review)
        $graceAttempt = $service->startOrResumeStudentAttempt($run, $this->studentGrace, $this->graceUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $graceAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Wrong->id]);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $graceAttempt->id, 'question_id' => $this->q2->id, 'selected_option_id' => $this->q2True->id]);
        $service->submitStudentAttempt($run, $graceAttempt);

        // Charles: In Progress (saved Q1 = Planck Constant, not yet submitted)
        $charlesAttempt = $service->startOrResumeStudentAttempt($run, $this->studentCharles, $this->charlesUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $charlesAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Correct->id]);

        $results = $service->getRunResultsSummary($run);
        $summary = $results['summary'];

        $this->assertSame(4, $summary['joined_count']);
        $this->assertSame(1, $summary['in_progress_count']);
        $this->assertSame(3, $summary['submitted_count']);
        $this->assertSame(2, $summary['passed_count']);
        $this->assertSame(66.7, $summary['pass_rate']);
        $this->assertSame(5.0, $summary['average_score']);
        $this->assertSame(50.0, $summary['average_percentage']);
        $this->assertSame(10.0, $summary['highest_score']);
        $this->assertSame(0.0, $summary['lowest_score']);

        $studentRows = $results['student_results'];
        $this->assertSame('Ada Lovelace', $studentRows->get(0)['student_name']);
        $this->assertSame(1, $studentRows->get(0)['rank']);
        $this->assertSame(10.0, $studentRows->get(0)['score']);
        $this->assertSame('Alan Turing', $studentRows->get(1)['student_name']);
        $this->assertSame(2, $studentRows->get(1)['rank']);
        $this->assertSame('Grace Hopper', $studentRows->get(2)['student_name']);
        $this->assertSame(3, $studentRows->get(2)['rank']);
        $this->assertSame('Charles Babbage', $studentRows->get(3)['student_name']);
        $this->assertNull($studentRows->get(3)['rank']);
        $this->assertSame('in_progress', $studentRows->get(3)['status']);

        // Question 1: among 3 graded submissions -> Ada + Alan correct (2/3 = 66.7%), plus Charles's in-progress live answer = 4 total live answers
        $q1Row = $results['question_breakdown']->firstWhere('question_id', $this->q1->id);
        $this->assertNotNull($q1Row);
        $this->assertSame(3, $q1Row['graded_responses_count']);
        $this->assertSame(4, $q1Row['live_answers_count']);
        $this->assertSame(2, $q1Row['correct_count']);
        $this->assertSame(66.7, $q1Row['accuracy_percentage']);
        $planckOpt = collect($q1Row['options_distribution'])->firstWhere('option_id', $this->q1Correct->id);
        $this->assertNotNull($planckOpt);
        $this->assertSame(3, $planckOpt['chosen_count']);
        $this->assertSame(75.0, $planckOpt['percentage']);
    }

    public function test_lecturer_console_displays_instant_results_filters_question_breakdown_and_exports_csv(): void
    {
        /** @var LiveQuizRunService $service */
        $service = app(LiveQuizRunService::class);
        $run = $service->launchImmediate($this->liveQuiz, $this->teacher, $this->session, 600, false);

        $adaAttempt = $service->startOrResumeStudentAttempt($run, $this->studentAda, $this->adaUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $adaAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Correct->id]);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $adaAttempt->id, 'question_id' => $this->q2->id, 'selected_option_id' => $this->q2False->id]);
        $service->submitStudentAttempt($run, $adaAttempt);

        $alanAttempt = $service->startOrResumeStudentAttempt($run, $this->studentAlan, $this->alanUser);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $alanAttempt->id, 'question_id' => $this->q1->id, 'selected_option_id' => $this->q1Wrong->id]);
        QuizAttemptAnswer::create(['quiz_attempt_id' => $alanAttempt->id, 'question_id' => $this->q2->id, 'selected_option_id' => $this->q2True->id]);
        $service->submitStudentAttempt($run, $alanAttempt);

        $component = Livewire::actingAs($this->teacher)
            ->test(LiveQuizConsole::class, ['quiz' => $this->liveQuiz->id, 'run' => $run->id])
            ->assertSee('Instant Auto-Marked Results')
            ->assertSee('Ada Lovelace')
            ->assertSee('10.0 / 10.0')
            ->assertSee('100.0%')
            ->assertSee('Alan Turing')
            ->assertSee('0.0 / 10.0')
            ->set('resultsSearch', 'ASI-26-00401')
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Alan Turing')
            ->set('resultsSearch', '')
            ->call('setResultsTab', 'questions')
            ->assertSee('Which constant relates photon energy to frequency?')
            ->assertSee('Planck Constant')
            ->assertSee('50.0% accuracy');

        $component->call('exportResultsCsv')->assertFileDownloaded();

        $csvResponse = $service->exportRunResultsCsv($run);
        ob_start();
        $csvResponse->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('ASI-26-00401', $csv);
        $this->assertStringContainsString('Ada Lovelace', $csv);
        $this->assertStringContainsString('10.00', $csv);

        // Cross-institution teacher is forbidden from viewing this live quiz console or results
        $this->actingAs($this->otherTeacher)
            ->get(route('teacher.quizzes.live', ['quiz' => $this->liveQuiz->id, 'run' => $run->id]))
            ->assertForbidden();
    }
}
