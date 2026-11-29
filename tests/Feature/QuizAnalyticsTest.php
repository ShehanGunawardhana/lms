<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Livewire\Student\QuizAttemptRunner;
use App\Livewire\Teacher\QuizAnalytics;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QuizAnalyticsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class QuizAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $teacher;

    private User $student1;

    private User $student2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex High School',
            'slug' => 'apex-high',
            'code' => 'APX',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->student1 = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Alice Johnson',
            'email' => 'alice@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->student1->assignRole(RoleName::Student->value);

        $this->student2 = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Bob Smith',
            'email' => 'bob@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->student2->assignRole(RoleName::Student->value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createQuiz(array $attributes = []): Quiz
    {
        return Quiz::create(array_merge([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Biology Photosynthesis Test',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'pass_percentage' => 60.0,
            'total_marks' => 20.0,
            'time_limit_minutes' => 30,
        ], $attributes));
    }

    public function test_show_answers_policy_after_submission_shows_answers_immediately(): void
    {
        $quiz = $this->createQuiz([
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Chlorophyll Role',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'What is the main role of chlorophyll?',
            'explanation' => 'Chlorophyll absorbs sunlight in thylakoid membranes.',
            'default_marks' => 10.0,
        ]);
        $optA = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Absorb sunlight energy',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Store glucose',
            'is_correct' => false,
            'order_position' => 2,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q->id,
            'order_position' => 1,
            'marks' => 10.0,
        ]);

        $this->actingAs($this->student1);

        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt')
            ->call('selectSingleOption', $optA->id)
            ->call('submitAttempt')
            ->assertSee('Detailed Question Review')
            ->assertSee('Correct Answer:')
            ->assertSee('Absorb sunlight energy')
            ->assertSee('Chlorophyll absorbs sunlight in thylakoid membranes.');
    }

    public function test_show_answers_policy_after_closing_hides_answers_before_deadline_and_reveals_after(): void
    {
        $closingTime = now()->addHours(2);
        $quiz = $this->createQuiz([
            'show_answers_policy' => QuizShowAnswersPolicy::AfterClosing,
            'ends_at' => $closingTime,
        ]);

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Stomata Gas Exchange',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'Which cells regulate stomata openings?',
            'explanation' => 'Guard cells swell and shrink to control stomata.',
            'default_marks' => 10.0,
        ]);
        $opt = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Guard Cells',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q->id,
            'order_position' => 1,
            'marks' => 10.0,
        ]);

        $this->actingAs($this->student1);

        // While quiz is still open, answers are hidden
        $runner = Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt')
            ->call('selectSingleOption', $opt->id)
            ->call('submitAttempt')
            ->assertDontSee('Detailed Question Review')
            ->assertDontSee('Guard cells swell and shrink')
            ->assertSee('Correct answers and detailed explanations will be revealed after this quiz closes');

        // Advance time past closing deadline
        Carbon::setTestNow(now()->addHours(3));

        /** @var QuizAttempt $attempt */
        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->latest()->first();

        // Re-render runner with completed attempt
        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz, 'attempt' => $attempt])
            ->assertSee('Detailed Question Review')
            ->assertSee('Correct Answer:')
            ->assertSee('Guard cells swell and shrink to control stomata.');
    }

    public function test_show_answers_policy_never_always_hides_answers(): void
    {
        $quiz = $this->createQuiz([
            'show_answers_policy' => QuizShowAnswersPolicy::Never,
        ]);

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'ATP Synthase Function',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'Where does ATP Synthase operate?',
            'explanation' => 'Operates across the inner mitochondrial and thylakoid membranes.',
            'default_marks' => 10.0,
        ]);
        $opt = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Thylakoid Membrane',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q->id,
            'order_position' => 1,
            'marks' => 10.0,
        ]);

        $this->actingAs($this->student1);

        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt')
            ->call('selectSingleOption', $opt->id)
            ->call('submitAttempt')
            ->assertDontSee('Detailed Question Review')
            ->assertDontSee('Operates across the inner mitochondrial')
            ->assertSee('Detailed answers and explanations are hidden by the instructor for this quiz.');
    }

    public function test_teacher_and_admin_bypass_show_answers_policy(): void
    {
        $quiz = $this->createQuiz([
            'show_answers_policy' => QuizShowAnswersPolicy::Never,
        ]);

        expect($quiz->canShowAnswersToUser($this->student1))->toBeFalse();
        expect($quiz->canShowAnswersToUser($this->teacher))->toBeTrue();
    }

    public function test_teacher_can_view_quiz_analytics_with_summary_metrics(): void
    {
        $quiz = $this->createQuiz([
            'total_marks' => 20.0,
            'pass_percentage' => 50.0,
        ]);

        // Attempt 1: Alice scores 18/20 (Passed)
        QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student1->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(20),
            'completed_at' => now()->subMinutes(5),
            'score' => 18.0,
            'total_marks' => 20.0,
            'percentage' => 90.0,
            'passed' => true,
            'is_fully_graded' => true,
            'time_spent_seconds' => 900,
        ]);

        // Attempt 2: Bob scores 8/20 (Failed)
        QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student2->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(15),
            'completed_at' => now()->subMinutes(5),
            'score' => 8.0,
            'total_marks' => 20.0,
            'percentage' => 40.0,
            'passed' => false,
            'is_fully_graded' => true,
            'time_spent_seconds' => 600,
        ]);

        $this->actingAs($this->teacher);

        Livewire::test(QuizAnalytics::class, ['quiz' => $quiz])
            ->assertSee('Biology Photosynthesis Test')
            ->assertSee('Class Average')
            ->assertSee('65%') // (90 + 40) / 2 = 65%
            ->assertSee('13 / 20 pts') // (18 + 8) / 2 = 13.0
            ->assertSee('Pass Rate')
            ->assertSee('50%') // 1 of 2 passed
            ->assertSee('Score Range')
            ->assertSee('18 / 8');
    }

    public function test_difficulty_breakdown_calculates_performance_across_easy_medium_hard(): void
    {
        $quiz = $this->createQuiz(['total_marks' => 30.0]);

        $qEasy = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Easy Question',
            'type' => QuestionType::SingleChoice,
            'difficulty' => QuestionDifficulty::Easy,
            'question_text' => 'Easy definition',
            'default_marks' => 10.0,
        ]);
        $qHard = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Hard Question',
            'type' => QuestionType::SingleChoice,
            'difficulty' => QuestionDifficulty::Hard,
            'question_text' => 'Hard derivation',
            'default_marks' => 20.0,
        ]);

        QuizQuestion::create(['quiz_id' => $quiz->id, 'question_id' => $qEasy->id, 'order_position' => 1, 'marks' => 10.0]);
        QuizQuestion::create(['quiz_id' => $quiz->id, 'question_id' => $qHard->id, 'order_position' => 2, 'marks' => 20.0]);

        $attempt = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student1->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
            'score' => 10.0,
            'total_marks' => 30.0,
            'percentage' => 33.3,
            'passed' => false,
            'is_fully_graded' => true,
            'time_spent_seconds' => 600,
        ]);

        // Student answered Easy correctly (+10), Hard incorrectly (0)
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $qEasy->id,
            'marks_awarded' => 10.0,
            'is_correct' => true,
        ]);
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $qHard->id,
            'marks_awarded' => 0.0,
            'is_correct' => false,
        ]);

        $service = app(QuizAnalyticsService::class);
        $breakdown = $service->getDifficultyBreakdown($quiz);

        expect($breakdown['easy']['question_count'])->toBe(1);
        expect($breakdown['easy']['accuracy_percentage'])->toBe(100.0);
        expect($breakdown['hard']['question_count'])->toBe(1);
        expect($breakdown['hard']['accuracy_percentage'])->toBe(0.0);

        $this->actingAs($this->teacher);

        Livewire::test(QuizAnalytics::class, ['quiz' => $quiz])
            ->call('setActiveTab', 'difficulty')
            ->assertSee('Easy')
            ->assertSee('100%')
            ->assertSee('Hard')
            ->assertSee('0%');
    }

    public function test_question_item_analysis_tracks_success_rates_and_option_distractors(): void
    {
        $quiz = $this->createQuiz();

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Mitochondria Organelle',
            'type' => QuestionType::SingleChoice,
            'difficulty' => QuestionDifficulty::Medium,
            'question_text' => 'Powerhouse of cell?',
            'default_marks' => 5.0,
        ]);
        $optA = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Mitochondria',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        $optB = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Ribosome',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        QuizQuestion::create(['quiz_id' => $quiz->id, 'question_id' => $q->id, 'order_position' => 1, 'marks' => 5.0]);

        $attempt1 = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student1->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now(),
            'completed_at' => now(),
            'score' => 5.0,
            'total_marks' => 5.0,
            'percentage' => 100.0,
            'passed' => true,
            'is_fully_graded' => true,
            'time_spent_seconds' => 120,
        ]);
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt1->id,
            'question_id' => $q->id,
            'selected_option_id' => $optA->id,
            'marks_awarded' => 5.0,
            'is_correct' => true,
        ]);

        $attempt2 = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student2->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now(),
            'completed_at' => now(),
            'score' => 0.0,
            'total_marks' => 5.0,
            'percentage' => 0.0,
            'passed' => false,
            'is_fully_graded' => true,
            'time_spent_seconds' => 100,
        ]);
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt2->id,
            'question_id' => $q->id,
            'selected_option_id' => $optB->id,
            'marks_awarded' => 0.0,
            'is_correct' => false,
        ]);

        $this->actingAs($this->teacher);

        Livewire::test(QuizAnalytics::class, ['quiz' => $quiz])
            ->call('setActiveTab', 'questions')
            ->assertSee('Mitochondria Organelle')
            ->assertSee('Success Rate')
            ->assertSee('50%') // 1 out of 2 correct
            ->assertSee('Mitochondria')
            ->assertSee('Ribosome');
    }

    public function test_student_results_table_supports_search_filter_and_csv_export(): void
    {
        $quiz = $this->createQuiz([
            'total_marks' => 10.0,
            'pass_percentage' => 50.0,
        ]);

        $attempt1 = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student1->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
            'score' => 9.0,
            'total_marks' => 10.0,
            'percentage' => 90.0,
            'passed' => true,
            'is_fully_graded' => true,
            'time_spent_seconds' => 300,
        ]);

        QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->student2->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
            'score' => 3.0,
            'total_marks' => 10.0,
            'percentage' => 30.0,
            'passed' => false,
            'is_fully_graded' => true,
            'time_spent_seconds' => 200,
        ]);

        $this->actingAs($this->teacher);

        $test = Livewire::test(QuizAnalytics::class, ['quiz' => $quiz])
            ->call('setActiveTab', 'students')
            ->assertSee('Alice Johnson')
            ->assertSee('Bob Smith')
            ->set('search', 'Alice')
            ->assertSee('Alice Johnson')
            ->assertDontSee('Bob Smith')
            ->set('search', '')
            ->set('statusFilter', 'passed')
            ->assertSee('Alice Johnson')
            ->assertDontSee('Bob Smith');

        // Test attempt review modal
        $test->call('viewAttempt', $attempt1->id)
            ->assertSet('showAttemptModal', true)
            ->assertSee('Attempt Review: Alice Johnson')
            ->call('closeAttemptModal')
            ->assertSet('showAttemptModal', false);

        // Test CSV export from service & component
        $csvResponse = app(QuizAnalyticsService::class)->exportStudentResultsCsv($quiz);
        $this->assertInstanceOf(StreamedResponse::class, $csvResponse);
        $this->assertSame('text/csv; charset=UTF-8', $csvResponse->headers->get('content-type'));
        $this->assertStringContainsString('attachment; filename="quiz-', (string) $csvResponse->headers->get('content-disposition'));

        $test->call('exportCsv');
    }

    public function test_multi_institution_isolation_and_unauthorized_access(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Foreign Academy',
            'slug' => 'foreign-academy',
            'code' => 'FRG',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignTeacher = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignTeacher->assignRole(RoleName::Teacher->value);

        $quiz = $this->createQuiz();

        // Foreign teacher cannot view quiz from another institution
        $this->actingAs($foreignTeacher);
        app(InstitutionContext::class)->set($otherInstitution);

        Livewire::test(QuizAnalytics::class, ['quiz' => $quiz])
            ->assertNotFound();

        // Student cannot access teacher analytics
        $this->actingAs($this->student1);
        app(InstitutionContext::class)->set($this->institution);

        $this->get(route('teacher.quizzes.analytics', $quiz->id))
            ->assertForbidden();
    }
}
