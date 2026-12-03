<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Student\MaterialsLibrary;
use App\Livewire\Teacher\MaterialManager;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class MaterialOnlinePaperLinkTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $teacher;

    private User $studentUser;

    private Student $student;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private ClassSession $decSession;

    private Quiz $decPaper;

    private Quiz $novPaper;

    private Quiz $draftPaper;

    private Quiz $chemPaper;

    private Quiz $standaloneQuiz;

    private Quiz $otherInstQuiz;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'fees.grace_days',
            'value' => '7',
            'type' => 'integer',
        ]);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Academy',
            'slug' => 'horizon',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'admin@apex.edu',
            'status' => 'active',
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'student@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00501',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Chemistry 2026',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 3500.00,
            'status' => 'active',
        ]);

        $this->decSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Model Paper Discussion',
            'date' => '2026-12-08',
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-12-01',
            'base_amount' => 4000.00,
            'discount_amount' => 0.00,
            'amount' => 4000.00,
            'status' => PaymentStatus::Paid,
            'submitted_by' => $this->studentUser->id,
            'submitted_at' => now()->subDay(),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subHours(10),
        ]);

        $this->decPaper = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'December Physics Model Paper I',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 45,
            'pass_percentage' => 50,
            'total_marks' => 100,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        $this->novPaper = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'November Physics Timed Paper',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 30,
            'pass_percentage' => 50,
            'total_marks' => 50,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        $this->draftPaper = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Upcoming Final Exam Draft',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Draft,
            'time_limit_minutes' => 60,
            'pass_percentage' => 50,
            'total_marks' => 100,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterClosing,
        ]);

        $this->chemPaper = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => $this->chemistryClass->id,
            'title' => 'Chemistry MCQ Paper',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 30,
            'pass_percentage' => 50,
            'total_marks' => 50,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        $this->standaloneQuiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacher->id,
            'class_id' => null,
            'title' => 'Open General Knowledge Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 15,
            'pass_percentage' => 50,
            'total_marks' => 20,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);

        $this->otherInstQuiz = Quiz::create([
            'institution_id' => $this->otherInstitution->id,
            'created_by' => $this->teacher->id,
            'class_id' => null,
            'title' => 'Horizon National Exam',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'time_limit_minutes' => 60,
            'pass_percentage' => 50,
            'total_marks' => 100,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
        ]);
    }

    public function test_teacher_can_publish_online_paper_material_and_validation_guards_work(): void
    {
        Livewire::actingAs($this->teacher)
            ->test(MaterialManager::class)
            ->call('openCreateModal')
            ->set('formClassId', $this->physicsClass->id)
            ->set('formSessionId', $this->decSession->id)
            ->set('formTitle', 'Week 2 Model Paper Link')
            ->set('formKind', MaterialKind::Paper->value)
            ->set('formQuizId', $this->decPaper->id)
            ->set('formVisibility', MaterialVisibility::PaidOnly->value)
            ->set('formMonth', '2026-12')
            ->call('saveMaterial')
            ->assertOk()
            ->assertHasNoErrors();

        /** @var LearningMaterial $material */
        $material = LearningMaterial::where('title', 'Week 2 Model Paper Link')->firstOrFail();
        $this->assertSame(MaterialKind::Paper, $material->kind);
        $this->assertSame($this->decPaper->id, (int) $material->quiz_id);
        $this->assertSame(1, $this->decPaper->learningMaterials()->count());
        $this->assertStringContainsString(
            '/student/quizzes/'.$this->decPaper->id,
            (string) $material->getPaperUrl()
        );

        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        // Missing quiz_id rejects
        try {
            $service->create($this->teacher, $this->physicsClass, [
                'title' => 'Missing Paper',
                'kind' => MaterialKind::Paper->value,
            ]);
            $this->fail('Expected InvalidArgumentException when quiz_id is missing.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('online paper', strtolower($e->getMessage()));
        }

        // Quiz belonging to another class rejects
        try {
            $service->create($this->teacher, $this->physicsClass, [
                'title' => 'Cross Class Chem Paper',
                'kind' => MaterialKind::Paper->value,
                'quiz_id' => $this->chemPaper->id,
            ]);
            $this->fail('Expected InvalidArgumentException for wrong class paper.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('different class', strtolower($e->getMessage()));
        }

        // Quiz belonging to another institution rejects
        try {
            $service->create($this->teacher, $this->physicsClass, [
                'title' => 'Other Inst Paper',
                'kind' => MaterialKind::Paper->value,
                'quiz_id' => $this->otherInstQuiz->id,
            ]);
            $this->fail('Expected InvalidArgumentException for cross-institution paper.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not found', strtolower($e->getMessage()));
        }
    }

    public function test_materials_library_renders_unlocked_paper_launch_cta_and_hides_locked_paper_url(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $decMaterial = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->decSession->id,
            'title' => 'Dec Mechanics Paper Link',
            'kind' => MaterialKind::Paper->value,
            'quiz_id' => $this->decPaper->id,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-12-01',
        ]);

        $draftMaterial = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->decSession->id,
            'title' => 'Dec Upcoming Draft Paper',
            'kind' => MaterialKind::Paper->value,
            'quiz_id' => $this->draftPaper->id,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-12-01',
        ]);

        $novLockedMaterial = $service->create($this->teacher, $this->physicsClass, [
            'title' => 'Nov Locked Online Paper',
            'kind' => MaterialKind::Paper->value,
            'quiz_id' => $this->novPaper->id,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-11-01',
        ]);

        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->assertSee('Dec Mechanics Paper Link')
            ->assertSee('Open Online Paper')
            ->assertSee('45 min')
            ->assertSee((string) $decMaterial->getPaperUrl())
            ->assertSee('Paper Scheduled Soon')
            ->assertSee('Nov Locked Online Paper')
            ->assertSee('Upload your slip')
            // Locked paper URL MUST NOT leak into DOM!
            ->assertDontSee((string) $novLockedMaterial->getPaperUrl())
            ->assertDontSee('/student/quizzes/'.$this->novPaper->id)
            ->assertDontSee('/student/quizzes/'.$draftMaterial->quiz_id);
    }

    public function test_quiz_attempt_runner_gates_material_linked_papers_without_blocking_standalone_quizzes(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $decMaterial = $service->create($this->teacher, $this->physicsClass, [
            'title' => 'Paid Dec Online Paper',
            'kind' => MaterialKind::Paper->value,
            'quiz_id' => $this->decPaper->id,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-12-01',
        ]);

        $novLockedMaterial = $service->create($this->teacher, $this->physicsClass, [
            'title' => 'Unpaid Nov Online Paper',
            'kind' => MaterialKind::Paper->value,
            'quiz_id' => $this->novPaper->id,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-11-01',
        ]);

        // 1. Paid student opens linked December paper cleanly (both with ?material= and direct URL)
        $this->actingAs($this->studentUser)
            ->get((string) $decMaterial->getPaperUrl())
            ->assertOk()
            ->assertSee('December Physics Model Paper I');

        $this->actingAs($this->studentUser)
            ->get(route('student.quizzes.show', ['quiz' => $this->decPaper->id]))
            ->assertOk();

        // 2. Unpaid November paper is BLOCKED (403) both via ?material= and direct quiz URL bypass!
        $this->actingAs($this->studentUser)
            ->get((string) $novLockedMaterial->getPaperUrl())
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->get(route('student.quizzes.show', ['quiz' => $this->novPaper->id]))
            ->assertForbidden();

        // 3. Switching November paper material visibility to Preview immediately grants access
        $service->toggleFlag($novLockedMaterial, 'visibility', $this->teacher);

        $this->actingAs($this->studentUser)
            ->get((string) $novLockedMaterial->getPaperUrl())
            ->assertOk()
            ->assertSee('November Physics Timed Paper');

        // 4. Standalone quiz (not linked in learning_materials) remains freely accessible
        $this->actingAs($this->studentUser)
            ->get(route('student.quizzes.show', ['quiz' => $this->standaloneQuiz->id]))
            ->assertOk()
            ->assertSee('Open General Knowledge Quiz');
    }
}
