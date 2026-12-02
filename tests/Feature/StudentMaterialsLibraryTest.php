<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Student\MaterialsLibrary;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\FreeCard;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StudentMaterialsLibraryTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $teacher;

    private User $cashier;

    private User $studentUser;

    private User $otherStudentUser;

    private User $parentUser;

    private Student $student;

    private Student $secondChild;

    private Student $otherInstitutionStudent;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    private ClassSession $decSession;

    private ClassSession $novSession;

    private LearningMaterial $decUnlockedNote;

    private LearningMaterial $decUnlockedFile;

    private LearningMaterial $novLockedNote;

    private LearningMaterial $novLockedLink;

    private LearningMaterial $novPreviewLink;

    private LearningMaterial $novClassLevelLockedFile;

    private LearningMaterial $unenrolledMathMaterial;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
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
            'name' => 'Horizon Institute',
            'slug' => 'horizon',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'cashier@apex.edu',
            'status' => 'active',
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->otherStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'charles@apex.edu',
            'status' => 'active',
        ]);
        $this->otherStudentUser->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'parent@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00021',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->secondChild = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->otherStudentUser->id,
            'student_code' => 'ASI-26-00022',
            'first_name' => 'Charles',
            'last_name' => 'Babbage',
            'dob' => '2008-01-15',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->otherInstitutionStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'student_code' => 'HOR-26-00099',
            'first_name' => 'Outside',
            'last_name' => 'Student',
            'dob' => '2007-09-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'mother',
        ]);
        $guardian->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'is_primary' => true,
        ]);
        $guardian->students()->attach($this->secondChild->id, [
            'institution_id' => $this->institution->id,
            'is_primary' => false,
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

        $this->mathClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Combined Math 2026',
            'subject' => 'Mathematics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4500.00,
            'status' => 'active',
        ]);

        $this->decSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Electromagnetism Lab',
            'date' => '2026-12-08',
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        $this->novSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Thermodynamics Part 1',
            'date' => '2026-11-12',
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

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->secondChild->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $pdfDec = UploadedFile::fake()->createWithContent(
            'em-handout.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );
        $pdfNov = UploadedFile::fake()->createWithContent(
            'nov-formula.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );

        $this->decUnlockedNote = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->decSession->id,
            'title' => 'Faraday Law Derivation',
            'kind' => MaterialKind::Note->value,
            'content' => 'SECRET_UNLOCKED_DEC_NOTE_CONTENT',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decUnlockedFile = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->decSession->id,
            'title' => 'EM Worksheet PDF',
            'kind' => MaterialKind::File->value,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ], $pdfDec);

        $this->novLockedNote = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->novSession->id,
            'title' => 'Carnot Cycle Deep Dive',
            'kind' => MaterialKind::Note->value,
            'content' => 'SECRET_LOCKED_NOV_CONTENT_MUST_NOT_LEAK',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => false,
            'is_downloadable' => true,
            'month' => '2026-11-01',
        ]);

        $this->novLockedLink = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->novSession->id,
            'title' => 'Locked Thermo Walkthrough Video',
            'kind' => MaterialKind::Link->value,
            'url' => 'https://secret.example.org/locked-thermo-video',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-11-01',
        ]);

        $this->novPreviewLink = $service->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->novSession->id,
            'title' => 'Thermo Syllabus Preview',
            'kind' => MaterialKind::Link->value,
            'url' => 'https://public.example.org/thermo-preview',
            'visibility' => MaterialVisibility::Preview->value,
            'month' => '2026-11-01',
        ]);

        $this->novClassLevelLockedFile = $service->create($this->teacher, $this->physicsClass, [
            'title' => 'November Formula Compendium',
            'kind' => MaterialKind::File->value,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-11-01',
        ], $pdfNov);

        $this->unenrolledMathMaterial = $service->create($this->teacher, $this->mathClass, [
            'title' => 'Matrices Unenrolled Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Not enrolled here',
            'visibility' => MaterialVisibility::Preview->value,
            'month' => '2026-12-01',
        ]);

        // Ada has paid December Physics ONLY; November Physics remains unpaid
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
            'reviewed_at' => now()->subHours(12),
        ]);
    }

    public function test_route_rbac_and_navigation_visibility(): void
    {
        $this->actingAs($this->studentUser)
            ->get(route('student.materials.index'))
            ->assertOk()
            ->assertSee('Lecture Materials Library')
            ->assertSee('My Fees & Payment Slips');

        $this->actingAs($this->studentUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Lecture Materials');

        $this->actingAs($this->parentUser)
            ->get(route('student.materials.index'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('student.materials.index', ['student' => $this->student->id]))
            ->assertOk();

        $this->actingAs($this->teacher)
            ->get(route('student.materials.index'))
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->get(route('student.materials.index'))
            ->assertForbidden();

        // Student cannot open another student's library via URL param
        $this->actingAs($this->studentUser)
            ->get(route('student.materials.index', ['student' => $this->secondChild->id]))
            ->assertForbidden();
    }

    public function test_library_groups_by_month_and_session_and_hides_locked_payloads_with_upload_slip_prompt(): void
    {
        $expectedFeeUrl = route('student.fees', [
            'student' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-11-01',
        ]);

        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            // Grouped month & session headers
            ->assertSee('December 2026')
            ->assertSee('November 2026')
            ->assertSee('Electromagnetism Lab')
            ->assertSee('Thermodynamics Part 1')
            ->assertSee('Class-Level Resources')
            // Enrolled class items appear, unenrolled class items never appear
            ->assertSee('Faraday Law Derivation')
            ->assertSee('EM Worksheet PDF')
            ->assertSee('Carnot Cycle Deep Dive')
            ->assertSee('Thermo Syllabus Preview')
            ->assertSee('November Formula Compendium')
            ->assertDontSee('Matrices Unenrolled Pack')
            // Unlocked items expose resources cleanly
            ->assertSee('Download File')
            ->assertSee('Read Notes')
            ->assertSee('https://public.example.org/thermo-preview')
            // Locked items show clear Upload your slip prompt pointing to StudentFeePayments
            ->assertSee('Upload your slip')
            ->assertSee($expectedFeeUrl)
            // Locked secret URLs, note contents, and file UUID download links NEVER leak into HTML!
            ->assertDontSee('https://secret.example.org/locked-thermo-video')
            ->assertDontSee('SECRET_LOCKED_NOV_CONTENT_MUST_NOT_LEAK')
            ->assertDontSee($this->novClassLevelLockedFile->file->uuid);
    }

    public function test_student_can_read_unlocked_note_and_is_blocked_from_opening_locked_note_server_side(): void
    {
        // Opening unlocked December note succeeds and displays note content
        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->call('openMaterialNote', $this->decUnlockedNote->id)
            ->assertOk()
            ->assertSet('showNoteModal', true)
            ->assertSet('readingTitle', 'Faraday Law Derivation')
            ->assertSee('SECRET_UNLOCKED_DEC_NOTE_CONTENT');

        // Direct tampered Livewire call attempting to open locked November note returns 403 Forbidden
        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->call('openMaterialNote', $this->novLockedNote->id)
            ->assertForbidden();
    }

    public function test_pending_and_rejected_slips_render_distinct_locked_states_and_filters_work(): void
    {
        // Create rejected payment for November
        $rejected = Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-11-01',
            'base_amount' => 4000.00,
            'discount_amount' => 0.00,
            'amount' => 4000.00,
            'status' => PaymentStatus::Rejected,
            'reject_reason' => 'Slip date illegible',
            'submitted_by' => $this->studentUser->id,
            'submitted_at' => now()->subDays(2),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subDay(),
        ]);

        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->assertSee('Slip Rejected')
            ->assertSee('Slip date illegible')
            ->assertSee('Upload your slip');

        // Upgrade slip to Pending -> prompt switches cleanly to verification pending notice
        $rejected->update(['status' => PaymentStatus::Pending, 'reject_reason' => null]);

        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->assertSee('Slip Pending Verification')
            ->assertSee('View Verification Status')
            ->assertDontSee('Upload your slip');

        // Access filter separates locked vs unlocked cleanly
        Livewire::actingAs($this->studentUser)
            ->test(MaterialsLibrary::class)
            ->set('accessFilter', 'unlocked')
            ->assertSee('Faraday Law Derivation')
            ->assertSee('Thermo Syllabus Preview')
            ->assertDontSee('Carnot Cycle Deep Dive')
            ->set('accessFilter', 'locked')
            ->assertSee('Carnot Cycle Deep Dive')
            ->assertDontSee('Faraday Law Derivation');
    }

    public function test_parent_child_switcher_and_multi_tenant_isolation(): void
    {
        // Grant Full FreeCard to Ada (first child) so her November unlocks cleanly while Charles (second child) stays locked
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Full,
            'status' => FreeCardStatus::Active,
            'reason' => 'Scholarship',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-10-01',
        ]);

        Livewire::actingAs($this->parentUser)
            ->test(MaterialsLibrary::class)
            ->assertSet('selectedStudentId', $this->student->id)
            ->assertDontSee('Upload your slip')
            ->set('selectedStudentId', $this->secondChild->id)
            ->assertSee('Upload your slip');

        // Cross-institution student cannot be inspected
        $this->actingAs($this->studentUser)
            ->get(route('student.materials.index', ['student' => $this->otherInstitutionStudent->id]))
            ->assertForbidden();
    }
}
