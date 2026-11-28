<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\QuestionType;
use App\Enums\QuizMode;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Parent\ParentChildProgressView;
use App\Livewire\Student\QuizAttemptRunner;
use App\Models\Guardian;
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
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuizNurseryModeTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $teacher;

    private User $parentUser;

    private Guardian $guardian;

    private Student $child1;

    private Student $child2;

    private SchoolClass $nurseryClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Sunny Smiles Nursery',
            'slug' => 'sunny-smiles',
            'code' => 'SSN',
            'type' => 'nursery',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Miss Honey',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Emily Vance',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $this->guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'mother',
        ]);

        $this->nurseryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Little Butterflies Playgroup',
            'kind' => ClassKind::NurseryGroup,
            'status' => 'active',
        ]);

        $this->child1 = Student::create([
            'institution_id' => $this->institution->id,
            'first_name' => 'Leo',
            'last_name' => 'Vance',
            'student_code' => 'NUR-001',
            'dob' => '2022-04-15',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Nursery,
        ]);
        $this->guardian->students()->attach($this->child1->id, ['institution_id' => $this->institution->id]);
        $this->child1->classes()->attach($this->nurseryClass->id, ['status' => 'active', 'institution_id' => $this->institution->id]);

        $this->child2 = Student::create([
            'institution_id' => $this->institution->id,
            'first_name' => 'Mia',
            'last_name' => 'Vance',
            'student_code' => 'NUR-002',
            'dob' => '2023-01-20',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Nursery,
        ]);
        $this->guardian->students()->attach($this->child2->id, ['institution_id' => $this->institution->id]);
        $this->child2->classes()->attach($this->nurseryClass->id, ['status' => 'active', 'institution_id' => $this->institution->id]);
    }

    private function createNurseryQuiz(array $attributes = []): Quiz
    {
        return Quiz::create(array_merge([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->nurseryClass->id,
            'title' => 'Animal Sounds & Shapes Fun',
            'description' => 'A playful nursery quiz matching animals and recognizing bright colors.',
            'mode' => QuizMode::Nursery,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 15, // Even if set, nursery mode ignores time limits
            'max_attempts' => 3,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
        ], $attributes));
    }

    public function test_nursery_quiz_has_no_timer_and_never_expires(): void
    {
        $quiz = $this->createNurseryQuiz(['time_limit_minutes' => 10]);

        $question = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Animal Sound Question',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'Which animal says Woof?',
            'default_marks' => 5.0,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $question->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        $this->actingAs($this->parentUser);

        // Pre-attempt view shows No Timer
        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->assertSee('No Timer (Child Pace)')
            ->assertSee('Start Game with Child! 🌟');

        // Start attempt
        $runner = Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt');

        /** @var QuizAttempt $attempt */
        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->latest()->first();
        expect($attempt)->not->toBeNull();
        expect($attempt->getRemainingSeconds())->toBeNull();
        expect($attempt->hasTimeExpired())->toBeFalse();

        // Advance time by 2 hours
        Carbon::setTestNow(now()->addHours(2));

        expect($attempt->getRemainingSeconds())->toBeNull();
        expect($attempt->hasTimeExpired())->toBeFalse();

        // Runner does not expire or force autoSubmit
        $runner->call('loadQuestionAt', 0);
        expect($attempt->fresh()->isInProgress())->toBeTrue();

        Carbon::setTestNow(); // reset
    }

    public function test_parent_can_select_child_and_attempt_with_parent_assistance(): void
    {
        $quiz = $this->createNurseryQuiz();

        $q1 = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Sun Color Question',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'What color is the bright sun?',
            'default_marks' => 5.0,
        ]);
        $optYellow = QuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'Yellow',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'Blue',
            'is_correct' => false,
            'order_position' => 2,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q1->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        $this->actingAs($this->parentUser);

        // Mount runner: both children should appear
        $test = Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->assertSee('Leo Vance')
            ->assertSee('Mia Vance')
            ->assertSee('Parent-Assisted Nursery Mode');

        // Select Mia and start attempt
        $test->call('selectChild', $this->child2->id)
            ->call('startAttempt');

        /** @var QuizAttempt $attempt */
        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->latest()->first();
        expect($attempt->student_id)->toBe($this->child2->id);
        expect($attempt->is_parent_assisted)->toBeTrue();

        // Answer question
        $test->call('selectSingleOption', $optYellow->id)
            ->set('parentNotes', 'Mia loved picking the yellow color!')
            ->call('submitAttempt');

        $attempt->refresh();
        expect($attempt->isFinished())->toBeTrue();
        expect($attempt->score)->toBe(5.0);
        expect($attempt->reward_sticker)->not->toBeNull();
        expect($attempt->parent_notes)->toBe('Mia loved picking the yellow color!');
    }

    public function test_large_pictures_and_audio_read_aloud_prompts_render_in_nursery_mode(): void
    {
        $quiz = $this->createNurseryQuiz();

        $pictureQ = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Apple Picture Question',
            'type' => QuestionType::PictureChoice,
            'question_text' => 'Touch the red apple in the picture basket',
            'settings' => [
                'audio_path' => 'audio/apple-prompt.mp3',
                'image_path' => 'images/basket.jpg',
            ],
            'default_marks' => 5.0,
        ]);
        $optApple = QuestionOption::create([
            'question_id' => $pictureQ->id,
            'option_text' => 'Red Apple',
            'image_path' => 'images/apple.jpg',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $pictureQ->id,
            'option_text' => 'Green Leaf',
            'image_path' => 'images/leaf.jpg',
            'is_correct' => false,
            'order_position' => 2,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $pictureQ->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        $this->actingAs($this->parentUser);

        $runner = Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt')
            ->assertSee('Read Aloud')
            ->assertSee('Audio Story Prompt')
            ->assertSee('Touch or click your favorite answer picture:')
            ->assertSee('Red Apple')
            ->assertSee('Green Leaf');

        // Select picture choice option
        $runner->call('selectSingleOption', $optApple->id)
            ->assertSee('Picked! 🌟');
    }

    public function test_nursery_quiz_completion_awards_sticker_and_cheerful_feedback(): void
    {
        $quiz = $this->createNurseryQuiz(['pass_percentage' => 50.0]);

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Bird Flight Question',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'Can birds fly high in the blue sky?',
            'default_marks' => 5.0,
        ]);
        $optYes = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Yes',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        $this->actingAs($this->parentUser);

        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('startAttempt')
            ->call('selectSingleOption', $optYes->id)
            ->call('submitAttempt')
            ->assertSee('Superstar Explorer! You Did It! 🌟')
            ->assertSee('Awarded Nursery Reward Sticker')
            ->assertSee('Completed with Joy!')
            ->assertSee('Play Again!')
            ->assertDontSee('Did Not Pass')
            ->assertDontSee('FAILED');
    }

    public function test_parent_child_progress_view_displays_published_quizzes_and_stickers(): void
    {
        $quiz = $this->createNurseryQuiz([
            'title' => 'Jungle Animals Explorer Game',
            'total_marks' => 5.0,
        ]);

        $q = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'title' => 'Lion Question',
            'type' => QuestionType::SingleChoice,
            'question_text' => 'Find the lion',
            'default_marks' => 5.0,
        ]);
        $opt = QuestionOption::create([
            'question_id' => $q->id,
            'option_text' => 'Lion',
            'is_correct' => true,
        ]);
        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $q->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);

        // Complete attempt for child1
        $this->actingAs($this->parentUser);

        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->call('selectChild', $this->child1->id)
            ->call('startAttempt')
            ->call('selectSingleOption', $opt->id)
            ->call('submitAttempt');

        // Check ParentChildProgressView for child1
        Livewire::test(ParentChildProgressView::class, ['student' => $this->child1])
            ->call('setActiveTab', 'quizzes')
            ->assertSee('Jungle Animals Explorer Game')
            ->assertSee('Completed')
            ->assertSee('Superstar! Awarded');
    }

    public function test_multi_institution_isolation_prevents_foreign_parent_access(): void
    {
        $otherInst = Institution::create([
            'name' => 'Hillside Nursery',
            'slug' => 'hillside-nursery',
            'code' => 'HSN',
            'type' => 'nursery',
            'is_active' => true,
        ]);

        $foreignParent = User::factory()->create([
            'institution_id' => $otherInst->id,
            'status' => 'active',
        ]);
        $foreignParent->assignRole(RoleName::Parent->value);

        $quiz = $this->createNurseryQuiz();

        $this->actingAs($foreignParent);

        Livewire::test(QuizAttemptRunner::class, ['quiz' => $quiz])
            ->assertNotFound();
    }
}
