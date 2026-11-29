<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Models\FileAsset;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use App\Services\StudentIdCardPdfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class StudentIdCardPdfTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private StudentIdCardPdfService $pdfService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Royal Horizon Academy',
            'slug' => 'royal-horizon',
            'code' => 'RHA',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Admin',
            'email' => 'admin@royalhorizon.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'RHA-26-00001',
            'first_name' => 'Naveen',
            'last_name' => 'Perera',
            'dob' => '2008-04-12',
            'gender' => 'male',
            'blood_group' => 'O+',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->pdfService = app(StudentIdCardPdfService::class);
    }

    public function test_generates_valid_cr80_id_card_pdf_binary_with_service(): void
    {
        $binary = $this->pdfService->renderPdfBinary($this->student, 'card');

        $this->assertNotEmpty($binary);
        $this->assertStringStartsWith('%PDF-', $binary);
        $this->assertGreaterThan(1000, strlen($binary));
    }

    public function test_generates_valid_a4_sheet_pdf_binary_with_service(): void
    {
        $binary = $this->pdfService->renderPdfBinary($this->student, 'sheet');

        $this->assertNotEmpty($binary);
        $this->assertStringStartsWith('%PDF-', $binary);
        $this->assertGreaterThan(1000, strlen($binary));
    }

    public function test_prepares_card_data_with_photo_qr_and_contacts(): void
    {
        // 1. Add emergency contact
        $this->student->emergencyContacts()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Sunil Perera',
            'relationship' => 'Father',
            'phone_primary' => '+94 77 123 4567',
            'priority' => 1,
        ]);

        // 2. Add enrolled class
        $class = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'title' => 'Advanced Level Physics',
            'slug' => 'al-physics',
            'teacher_id' => $this->admin->id,
            'capacity' => 40,
            'status' => 'active',
        ]);
        $this->student->classes()->attach($class->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        // 3. Issue active token
        app(QrService::class)->generateToken($this->student, $this->admin);

        $data = $this->pdfService->prepareCardData($this->student);

        $this->assertSame($this->student->id, $data['student']->id);
        $this->assertSame('Royal Horizon Academy', $data['institutionName']);
        $this->assertSame('Advanced Level Physics', $data['enrolledClass']);
        $this->assertSame('O+', $data['bloodGroup']);
        $this->assertSame('Sunil Perera', $data['emergencyContactName']);
        $this->assertSame('Father', $data['emergencyContactRelation']);
        $this->assertSame('+94 77 123 4567', $data['emergencyContactPhone']);
        $this->assertSame('NP', $data['initials']);
        $this->assertSame(1, $data['cardVersion']);
        $this->assertStringStartsWith('data:image/png;base64,', $data['qrDataUri']);
    }

    public function test_auto_issues_active_qr_token_if_student_has_none(): void
    {
        $this->assertNull($this->student->activeToken);

        $data = $this->pdfService->prepareCardData($this->student);

        $this->student->refresh();
        $this->assertNotNull($this->student->activeToken);
        $this->assertSame(1, $this->student->activeToken->version);
        $this->assertTrue($this->student->activeToken->is_active);
        $this->assertStringStartsWith('data:image/png;base64,', $data['qrDataUri']);
    }

    public function test_resolves_photo_data_uri_when_stored_on_disk(): void
    {
        Storage::fake('private');

        $fakeImage = UploadedFile::fake()->image('student_portrait.jpg', 300, 300);
        $path = $fakeImage->store('students/photos', 'private');

        $fileAsset = FileAsset::create([
            'institution_id' => $this->institution->id,
            'uuid' => (string) Str::uuid(),
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'student_portrait.jpg',
            'extension' => 'jpg',
            'mime_verified' => 'image/jpeg',
            'size' => 1234,
            'hash_sha256' => hash('sha256', 'fake-image-bytes'),
            'kind' => 'image',
            'scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'purpose' => 'profile_photo',
        ]);

        $this->student->update(['photo_file_id' => $fileAsset->id]);

        $data = $this->pdfService->prepareCardData($this->student);

        $this->assertNotNull($data['photoDataUri']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $data['photoDataUri']);
    }

    public function test_admin_can_download_id_card_pdf_via_route(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.students.id-card', $this->student));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment;', $disposition);
        $this->assertStringContainsString('filename=ID-Card-RHA-26-00001.pdf', $disposition);
    }

    public function test_admin_can_stream_id_card_pdf_for_print_preview(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.students.id-card', [
            'student' => $this->student,
            'stream' => 1,
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('inline;', $disposition);
        $this->assertStringContainsString('filename=ID-Card-RHA-26-00001.pdf', $disposition);
    }

    public function test_admin_can_download_printable_a4_badge_sheet(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.students.id-card', [
            'student' => $this->student,
            'format' => 'sheet',
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_enrolled_teacher_can_download_student_id_card(): void
    {
        $teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $teacher->assignRole(RoleName::Teacher->value);

        $class = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'title' => 'Grade 11 Chemistry',
            'slug' => 'g11-chemistry',
            'teacher_id' => $teacher->id,
            'capacity' => 30,
            'status' => 'active',
        ]);
        $this->student->classes()->attach($class->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->get(route('students.id-card', $this->student));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_unrelated_teacher_cannot_download_student_id_card(): void
    {
        $unrelatedTeacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $unrelatedTeacher->assignRole(RoleName::Teacher->value);

        $response = $this->actingAs($unrelatedTeacher)->get(route('students.id-card', $this->student));
        $response->assertForbidden();
    }

    public function test_guardian_can_download_linked_child_id_card(): void
    {
        $parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $parentUser->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $parentUser->id,
            'name' => 'Kamal Perera',
            'relationship' => 'Parent',
            'phone' => '+94 71 999 8888',
            'email' => $parentUser->email,
        ]);
        $this->student->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Father',
            'is_primary' => true,
        ]);

        $response = $this->actingAs($parentUser)->get(route('students.id-card', $this->student));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_unlinked_parent_cannot_download_student_id_card(): void
    {
        $strangerParent = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $strangerParent->assignRole(RoleName::Parent->value);

        $response = $this->actingAs($strangerParent)->get(route('students.id-card', $this->student));
        $response->assertForbidden();
    }

    public function test_student_can_download_their_own_id_card(): void
    {
        $studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $studentUser->assignRole(RoleName::Student->value);

        $this->student->update(['user_id' => $studentUser->id]);

        $response = $this->actingAs($studentUser)->get(route('students.id-card', $this->student));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_other_student_cannot_download_another_student_id_card(): void
    {
        $otherStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $otherStudentUser->assignRole(RoleName::Student->value);

        $response = $this->actingAs($otherStudentUser)->get(route('students.id-card', $this->student));
        $response->assertForbidden();
    }

    public function test_cross_institution_admin_is_forbidden_due_to_tenancy(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Foreign Academy',
            'slug' => 'foreign-academy',
            'code' => 'FA',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $response = $this->actingAs($foreignAdmin)->get(route('students.id-card', $this->student));
        $response->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('students.id-card', $this->student));
        $response->assertRedirect('/login');
    }

    public function test_student_registration_manager_ui_renders_id_card_links(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->set('tab', 'students')
            ->assertSee(route('admin.students.id-card', $this->student))
            ->assertSee('ID Card');
    }
}
