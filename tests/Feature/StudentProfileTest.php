<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Student\StudentProfile;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StudentProfileTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Premier Institute',
            'slug' => 'apex-premier',
            'code' => 'API',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Dean',
            'email' => 'dean@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Saman Kumara',
            'email' => 'saman@apex.edu',
            'phone' => '+94 77 111 2233',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'API-26-00099',
            'user_id' => $this->studentUser->id,
            'first_name' => 'Saman',
            'last_name' => 'Kumara',
            'dob' => '2007-09-24',
            'gender' => 'male',
            'blood_group' => 'B+',
            'medical_notes' => 'Mild seasonal asthma',
            'allergies' => 'Peanuts and penicillin',
            'emergency_notes' => 'Inhaler kept in student backpack',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);
    }

    public function test_admin_can_view_student_profile(): void
    {
        $response = $this->actingAs($this->admin)->get(route('students.profile', $this->student));

        $response->assertOk();
        $response->assertSee('Saman Kumara');
        $response->assertSee('API-26-00099');
        $response->assertSee('Mild seasonal asthma');
    }

    public function test_enrolled_teacher_can_view_student_profile(): void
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
            'title' => 'Pure Mathematics',
            'slug' => 'pure-math',
            'teacher_id' => $teacher->id,
            'capacity' => 50,
            'status' => 'active',
        ]);

        $this->student->classes()->attach($class->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->get(route('students.profile', $this->student));
        $response->assertOk();
        $response->assertSee('Pure Mathematics');
    }

    public function test_unrelated_teacher_cannot_view_student_profile(): void
    {
        $unrelatedTeacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $unrelatedTeacher->assignRole(RoleName::Teacher->value);

        $response = $this->actingAs($unrelatedTeacher)->get(route('students.profile', $this->student));
        $response->assertForbidden();
    }

    public function test_linked_guardian_can_view_student_profile(): void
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
            'name' => 'Nimal Kumara',
            'relationship' => 'Parent',
        ]);
        $this->student->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Father',
            'is_primary' => true,
        ]);

        $response = $this->actingAs($parentUser)->get(route('students.profile', $this->student));
        $response->assertOk();
        $response->assertSee('Saman Kumara');
    }

    public function test_unlinked_parent_cannot_view_student_profile(): void
    {
        $otherParent = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $otherParent->assignRole(RoleName::Parent->value);

        $response = $this->actingAs($otherParent)->get(route('students.profile', $this->student));
        $response->assertForbidden();
    }

    public function test_student_can_view_their_own_profile(): void
    {
        $response = $this->actingAs($this->studentUser)->get(route('students.profile', $this->student));
        $response->assertOk();
        $response->assertSee('Saman Kumara');
    }

    public function test_student_can_resolve_profile_via_shorthand_route(): void
    {
        $response = $this->actingAs($this->studentUser)->get(route('student.profile'));
        $response->assertOk();
        $response->assertSee('Saman Kumara');
        $response->assertSee('API-26-00099');
    }

    public function test_other_student_cannot_view_peer_profile(): void
    {
        $otherStudent = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $otherStudent->assignRole(RoleName::Student->value);

        $response = $this->actingAs($otherStudent)->get(route('students.profile', $this->student));
        $response->assertForbidden();
    }

    public function test_cross_institution_admin_is_forbidden(): void
    {
        $foreignInstitution = Institution::create([
            'name' => 'Overseas Campus',
            'slug' => 'overseas-campus',
            'code' => 'OC',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $foreignInstitution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $response = $this->actingAs($foreignAdmin)->get(route('students.profile', $this->student));
        $response->assertForbidden();
    }

    public function test_admin_can_update_student_personal_and_medical_details(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->call('openEditModal')
            ->assertSet('showEditModal', true)
            ->assertSet('first_name', 'Saman')
            ->set('first_name', 'Samantha')
            ->set('blood_group', 'AB+')
            ->set('allergies', 'Severe latex allergy')
            ->call('savePersonalInfo')
            ->assertSet('showEditModal', false);

        $this->student->refresh();
        $this->assertSame('Samantha', $this->student->first_name);
        $this->assertSame('AB+', $this->student->blood_group);
        $this->assertSame('Severe latex allergy', $this->student->allergies);
    }

    public function test_student_can_update_their_own_contact_and_emergency_notes(): void
    {
        Livewire::actingAs($this->studentUser)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->call('openEditModal')
            ->set('student_phone', '+94 77 999 8888')
            ->set('emergency_notes', 'Contact mother first in emergency')
            ->call('savePersonalInfo')
            ->assertSet('showEditModal', false);

        $this->student->refresh();
        $this->studentUser->refresh();
        $this->assertSame('Contact mother first in emergency', $this->student->emergency_notes);
        $this->assertSame('+94 77 999 8888', $this->studentUser->phone);
    }

    public function test_student_can_upload_new_id_portrait_photo(): void
    {
        Storage::fake('private');

        $fakePhoto = UploadedFile::fake()->image('student_new_portrait.jpg', 300, 300);

        Livewire::actingAs($this->studentUser)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->call('openPhotoModal')
            ->assertSet('showPhotoModal', true)
            ->set('new_photo', $fakePhoto)
            ->call('savePhoto')
            ->assertSet('showPhotoModal', false);

        $this->student->refresh();
        $this->assertNotNull($this->student->photo_file_id);
        $this->assertSame('student_new_portrait.jpg', $this->student->photo?->original_name);
    }

    public function test_can_manage_emergency_contacts_from_profile(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->call('openEmergencyContactModal')
            ->assertSet('showEmergencyContactModal', true)
            ->set('contact_name', 'Kanthi Kumara')
            ->set('contact_relationship', 'Mother')
            ->set('contact_phone_primary', '+94 71 555 4433')
            ->set('contact_priority', 1)
            ->call('saveEmergencyContact')
            ->assertSet('showEmergencyContactModal', false);

        $this->assertDatabaseHas('emergency_contacts', [
            'student_id' => $this->student->id,
            'name' => 'Kanthi Kumara',
            'phone_primary' => '+94 71 555 4433',
        ]);
    }

    public function test_admin_can_reissue_lost_card_from_profile_page(): void
    {
        app(QrService::class)->generateToken($this->student, $this->admin);

        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->set('tab', 'id-card')
            ->call('openReissueModal', 'reissue')
            ->assertSet('showReissueModal', true)
            ->set('reissueReason', 'Lost card reported on profile page')
            ->call('confirmReissue')
            ->assertSet('showReissueModal', false);

        $this->student->refresh();
        $this->assertSame(2, $this->student->activeToken->version);
    }

    public function test_tab_switching_renders_academic_and_class_sections(): void
    {
        // Add class
        $class = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'title' => 'Advanced Applied Math',
            'slug' => 'adv-applied-math',
            'teacher_id' => $this->admin->id,
            'capacity' => 30,
            'status' => 'active',
        ]);
        $this->student->classes()->attach($class->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        // Add assignment submission
        $assignment = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $class->id,
            'created_by' => $this->admin->id,
            'title' => 'Calculus Integration Set 1',
            'allowed_file_types' => ['pdf'],
            'total_marks' => 100,
            'deadline' => now()->addDays(5),
            'status' => 'published',
        ]);
        AssignmentSubmission::create([
            'institution_id' => $this->institution->id,
            'assignment_id' => $assignment->id,
            'student_id' => $this->student->id,
            'submitted_by' => $this->studentUser->id,
            'status' => 'graded',
            'marks' => 88,
            'version' => 1,
            'submitted_at' => now()->subDay(),
        ]);

        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->set('tab', 'classes')
            ->assertSee('Advanced Applied Math')
            ->set('tab', 'academics')
            ->assertSee('Calculus Integration Set 1')
            ->assertSee('88 / 100')
            ->set('tab', 'history')
            ->assertSee('Attendance History (§7.4)');
    }
}
