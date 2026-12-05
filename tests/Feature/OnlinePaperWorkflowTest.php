<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Livewire\Student\QuizAttemptRunner;
use App\Livewire\Teacher\QuestionBank;
use App\Livewire\Teacher\QuizGradingQueue;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OnlinePaperWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $teacher;

    private User $otherTeacher;

    private User $studentUser;

    private SchoolClass $physicsClass;

    private Question $mcqQuestion;

    private QuestionOption $mcqCorrectOption;

    private Question $fileQuestion;

    private Quiz $paperQuiz;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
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
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->otherTeacher = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Teacher',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherTeacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Lovelace',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics Structured Paper',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4500.00,
            'status' => 'active',
        ]);

        $this->mcqQuestion = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::SingleChoice,
            'title' => 'Planck Constant Question',
            'question_text' => 'What is the SI unit of Planck constant?',
            'difficulty' => QuestionDifficulty::Easy,
            'default_marks' => 5.0,
            'default_penalty_marks' => 0.0,
            'is_active' => true,
        ]);

        $this->mcqCorrectOption = QuestionOption::create([
            'question_id' => $this->mcqQuestion->id,
            'option_text' => 'Joule-second (J*s)',
            'is_correct' => true,
            'order_position' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $this->mcqQuestion->id,
            'option_text' => 'Watt per Kelvin',
            'is_correct' => false,
            'order_position' => 2,
        ]);

        $this->fileQuestion = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'type' => QuestionType::FileUpload,
            'title' => 'Structured Essay Derivation',
            'question_text' => 'Derive the photoelectric stopping potential equation and upload scanned workings.',
            'difficulty' => QuestionDifficulty::Hard,
            'default_marks' => 10.0,
            'default_penalty_marks' => 0.0,
            'explanation' => 'Award 4 marks for photon energy setup, 6 marks for stopping potential rearrangement.',
            'is_active' => true,
        ]);

        $this->paperQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Term 1 Physics Online Paper',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 30,
            'max_attempts' => 1,
            'pass_percentage' => 50.0,
            'total_marks' => 15.0,
            'starts_at' => Carbon::parse('2026-12-04 11:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-12-04 12:00:00', 'UTC'),
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        QuizQuestion::create([
            'quiz_id' => $this->paperQuiz->id,
            'question_id' => $this->mcqQuestion->id,
            'order_position' => 1,
            'marks' => 5.0,
        ]);
        QuizQuestion::create([
            'quiz_id' => $this->paperQuiz->id,
            'question_id' => $this->fileQuestion->id,
            'order_position' => 2,
            'marks' => 10.0,
        ]);
    }

    public function test_online_paper_enforces_timed_window_and_caps_attempt_remaining_time(): void
    {
        // Before starts_at (10:00 < 11:00): student cannot start attempt
        Livewire::actingAs($this->studentUser)
            ->test(QuizAttemptRunner::class, ['quiz' => $this->paperQuiz])
            ->assertSee('This quiz is currently closed.')
            ->call('startAttempt')
            ->assertSee('currently not available');

        $this->assertSame(0, QuizAttempt::where('quiz_id', $this->paperQuiz->id)->count());

        // Inside window at 11:45 (15 mins before ends_at, even though time_limit_minutes is 30 mins)
        Carbon::setTestNow(Carbon::parse('2026-12-04 11:45:00', 'UTC'));

        $component = Livewire::actingAs($this->studentUser)
            ->test(QuizAttemptRunner::class, ['quiz' => $this->paperQuiz])
            ->call('startAttempt')
            ->assertSee('What is the SI unit of Planck constant?');

        $attempt = QuizAttempt::where('quiz_id', $this->paperQuiz->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame(900, $attempt->getRemainingSeconds()); // Capped by 12:00 window end (15 mins)

        // Move past 12:00 window end -> next interaction auto-finalizes attempt as TimedOut
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:01:00', 'UTC'));

        $component->call('nextQuestion');

        $attempt->refresh();
        $this->assertSame(QuizAttemptStatus::TimedOut, $attempt->status);
    }

    public function test_teacher_creates_file_upload_question_and_student_completes_mixed_paper_then_teacher_grades_manually(): void
    {
        // Teacher creates a FileUpload question in Question Bank UI
        Livewire::actingAs($this->teacher)
            ->test(QuestionBank::class)
            ->call('openCreateModal')
            ->set('type', QuestionType::FileUpload->value)
            ->set('title', 'Optics Ray Diagram Upload')
            ->set('question_text', 'Draw and upload ray diagram for compound microscope.')
            ->set('default_marks', 10.0)
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $createdQ = Question::where('title', 'Optics Ray Diagram Upload')->first();
        $this->assertNotNull($createdQ);
        $this->assertSame(QuestionType::FileUpload, $createdQ->type);

        // Move inside Online Paper timed window
        Carbon::setTestNow(Carbon::parse('2026-12-04 11:10:00', 'UTC'));

        // Student answers MCQ + rejects spoofed PDF + uploads valid PDF signature solution
        $fakeBadFile = UploadedFile::fake()->createWithContent('spoofed.pdf', 'plain text pretending to be pdf');
        $validPdf = UploadedFile::fake()->createWithContent('workings.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");

        $runner = Livewire::actingAs($this->studentUser)
            ->test(QuizAttemptRunner::class, ['quiz' => $this->paperQuiz])
            ->call('startAttempt')
            ->call('selectSingleOption', $this->mcqCorrectOption->id)
            ->call('nextQuestion')
            ->assertSee('Upload Written Work / Solution File')
            ->set('answerFileUpload', $fakeBadFile)
            ->call('saveFileAnswer')
            ->assertSee('The file content does not match its declared type or is corrupt.')
            ->set('answerFileUpload', $validPdf)
            ->set('textAnswer', 'Stopping potential derivation attached on page 1.')
            ->call('saveFileAnswer')
            ->assertSee('workings.pdf')
            ->call('submitAttempt');

        $attempt = QuizAttempt::where('quiz_id', $this->paperQuiz->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame(QuizAttemptStatus::Completed, $attempt->status);
        $this->assertFalse($attempt->is_fully_graded); // FileUpload pending manual marking
        $this->assertTrue($attempt->hasPendingManualGrading());
        $this->assertSame(5.0, $attempt->score); // Auto-marked MCQ already scored 5.0

        $fileAnswer = QuizAttemptAnswer::where('quiz_attempt_id', $attempt->id)
            ->where('question_id', $this->fileQuestion->id)
            ->first();
        $this->assertNotNull($fileAnswer);
        $this->assertNotNull($fileAnswer->file_asset_id);
        $this->assertNull($fileAnswer->marks_awarded);

        $fileAsset = FileAsset::find($fileAnswer->file_asset_id);
        $this->assertNotNull($fileAsset);
        $this->assertSame('quiz_answer_upload', $fileAsset->purpose);

        // Signed download accessible to uploader & lecturer, forbidden to cross-institution user
        $signedUrl = $fileAnswer->getFileDownloadUrl();
        $this->assertNotNull($signedUrl);
        $this->actingAs($this->studentUser)->get($signedUrl)->assertOk();
        $this->actingAs($this->teacher)->get($signedUrl)->assertOk();
        $this->actingAs($this->otherTeacher)->get($signedUrl)->assertForbidden();

        // Teacher manually grades the uploaded answer inside QuizGradingQueue
        Livewire::actingAs($this->teacher)
            ->test(QuizGradingQueue::class, ['quiz' => $this->paperQuiz->id])
            ->assertSee('workings.pdf')
            ->call('openGradeModal', $fileAnswer->id)
            ->assertSee('Download Student File')
            ->assertSee('Stopping potential derivation attached on page 1.')
            ->set('marksAwarded', 8.0)
            ->set('teacherFeedback', 'Clear derivation, minor sign slip.')
            ->call('saveGrade')
            ->assertHasNoErrors();

        $fileAnswer->refresh();
        $attempt->refresh();

        $this->assertSame(8.0, $fileAnswer->marks_awarded);
        $this->assertTrue($fileAnswer->is_correct);
        $this->assertTrue($attempt->is_fully_graded);
        $this->assertSame(13.0, $attempt->score); // 5.0 MCQ + 8.0 Manual FileUpload
        $this->assertSame(86.67, $attempt->percentage);
        $this->assertTrue($attempt->passed);
    }
}
