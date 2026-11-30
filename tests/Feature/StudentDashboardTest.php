<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Http\Responses\LoginResponse;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Livewire\Auth\StudentActivation;
use App\Livewire\Student\StudentDashboard;
use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudentDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private User $studentUser;

    private SchoolClass $schoolClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Metro Technical University',
            'slug' => 'metro-tech',
            'code' => 'MTU',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Dean',
            'email' => 'dean@metrotech.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::SuperAdmin->value);

        // Student User
        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Daniel Miller',
            'email' => 'daniel.m@metrotech.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        // Student Record
        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00042',
            'user_id' => $this->studentUser->id,
            'first_name' => 'Daniel',
            'last_name' => 'Miller',
            'dob' => '2004-05-14',
            'gender' => 'male',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        // Generate QR Pass Token
        app(QrService::class)->generateToken($this->student, $this->admin);

        // Teacher & Class
        $teacherUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Charles Babbage',
            'email' => 'babbage@metrotech.edu',
            'status' => 'active',
        ]);
        $teacherUser->assignRole(RoleName::Teacher->value);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $teacherUser->id,
            'title' => 'Operating Systems & Architecture',
            'subject' => 'Computer Science',
            'room' => 'Hall C-101',
            'fee_amount' => 12500,
        ]);

        // Enroll Student
        $this->student->classes()->attach($this->schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);
    }

    public function test_student_dashboard_renders_successfully_with_real_student_data(): void
    {
        // Create an assignment and a quiz for the student's class
        Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'created_by' => $this->schoolClass->teacher_id,
            'title' => 'Process Synchronization Lab',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf', 'zip'],
            'max_file_size_mb' => 15,
            'deadline' => now()->addDays(4),
            'allow_late' => true,
            'resubmission_limit' => 3,
            'total_marks' => 50,
            'pass_marks' => 25,
        ]);

        Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'created_by' => $this->schoolClass->teacher_id,
            'title' => 'Virtual Memory Quick Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'pass_percentage' => 50.0,
            'total_marks' => 20.0,
            'time_limit_minutes' => 20,
        ]);

        $response = $this->actingAs($this->studentUser)
            ->get(route('student.dashboard'));

        $response->assertOk();
        $response->assertSee('Student Portal Dashboard');
        $response->assertSee('Daniel Miller');
        $response->assertSee('MTU-26-00042');
        $response->assertSee('Operating Systems & Architecture');
        $response->assertSee('Process Synchronization Lab');
        $response->assertSee('Virtual Memory Quick Quiz');
        $response->assertSee('Active Pass');
    }

    public function test_login_response_redirects_student_to_student_dashboard(): void
    {
        $loginResponse = new LoginResponse;
        $url = $loginResponse->getRedirectUrlForUser($this->studentUser);

        $this->assertEquals(route('student.dashboard'), $url);
    }

    public function test_central_dashboard_route_redirects_student_to_student_dashboard(): void
    {
        $response = $this->actingAs($this->studentUser)->get('/dashboard');

        $response->assertRedirect(route('student.dashboard'));
    }

    public function test_guest_is_redirected_to_login_when_accessing_student_dashboard(): void
    {
        $response = $this->get(route('student.dashboard'));

        $response->assertRedirect('/login');
    }

    public function test_non_student_user_is_forbidden_from_student_dashboard(): void
    {
        $parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Parent User',
            'email' => 'parent@example.com',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $parentUser->assignRole(RoleName::Parent->value);

        $response = $this->actingAs($parentUser)->get(route('student.dashboard'));

        $response->assertForbidden();
    }

    public function test_student_dashboard_handles_unlinked_student_user_gracefully(): void
    {
        $unlinkedStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Unlinked Student',
            'email' => 'unlinked@metrotech.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $unlinkedStudentUser->assignRole(RoleName::Student->value);

        $response = $this->actingAs($unlinkedStudentUser)->get(route('student.dashboard'));

        $response->assertOk();
        $response->assertSee(__('No Enrolled Student Profile Linked'));
        $response->assertSee(route('student.activate'));
    }

    public function test_student_dashboard_auto_generates_qr_pass_if_missing(): void
    {
        // Remove active token from student
        $this->student->tokens()->delete();
        $this->assertNull($this->student->fresh()->activeToken);

        $response = $this->actingAs($this->studentUser)->get(route('student.dashboard'));

        $response->assertOk();
        $this->assertNotNull($this->student->fresh()->activeToken);
    }

    public function test_student_can_open_and_close_qr_zoom_modal(): void
    {
        Livewire::actingAs($this->studentUser)
            ->test(StudentDashboard::class)
            ->assertSet('showQrModal', false)
            ->call('openQrModal')
            ->assertSet('showQrModal', true)
            ->call('closeQrModal')
            ->assertSet('showQrModal', false)
            ->call('toggleQrModal')
            ->assertSet('showQrModal', true);
    }

    public function test_student_self_service_activation_succeeds_with_valid_code_and_dob(): void
    {
        // Unlinked student created without user
        $newStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00099',
            'user_id' => null,
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2005-12-09',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        Livewire::test(StudentActivation::class)
            ->set('student_code', 'MTU-26-00099')
            ->set('dob', '2005-12-09')
            ->set('email', 'grace.hopper@metrotech.edu')
            ->set('password', 'Compiler#2026')
            ->set('password_confirmation', 'Compiler#2026')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertRedirect(route('student.dashboard'));

        $newStudent->refresh();
        $this->assertNotNull($newStudent->user_id);

        /** @var User $activatedUser */
        $activatedUser = User::find($newStudent->user_id);
        $this->assertEquals('grace.hopper@metrotech.edu', $activatedUser->email);
        $this->assertTrue($activatedUser->hasRole(RoleName::Student->value));
        $this->assertAuthenticatedAs($activatedUser);
    }

    public function test_student_activation_fails_with_wrong_dob(): void
    {
        $newStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00100',
            'user_id' => null,
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2004-06-23',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        Livewire::test(StudentActivation::class)
            ->set('student_code', 'MTU-26-00100')
            ->set('dob', '2004-06-24') // Wrong DOB
            ->set('email', 'alan@metrotech.edu')
            ->set('password', 'SecretPass#123')
            ->set('password_confirmation', 'SecretPass#123')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertHasErrors(['student_code']);

        $this->assertNull($newStudent->fresh()->user_id);
    }

    public function test_student_activation_fails_for_suspended_student(): void
    {
        $suspendedStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00101',
            'user_id' => null,
            'first_name' => 'Suspended',
            'last_name' => 'Student',
            'dob' => '2003-01-10',
            'status' => StudentStatus::Suspended,
            'kind' => StudentKind::Institute,
        ]);

        Livewire::test(StudentActivation::class)
            ->set('student_code', 'MTU-26-00101')
            ->set('dob', '2003-01-10')
            ->set('email', 'suspended@metrotech.edu')
            ->set('password', 'SecretPass#123')
            ->set('password_confirmation', 'SecretPass#123')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertHasErrors(['student_code']);
    }

    public function test_student_activation_fails_if_already_active(): void
    {
        Livewire::test(StudentActivation::class)
            ->set('student_code', $this->student->student_code)
            ->set('dob', $this->student->dob->format('Y-m-d'))
            ->set('email', 'another@metrotech.edu')
            ->set('password', 'SecretPass#123')
            ->set('password_confirmation', 'SecretPass#123')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertHasErrors(['student_code']);
    }

    public function test_student_activation_rejects_email_already_used_by_another_user(): void
    {
        $anotherStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00102',
            'user_id' => null,
            'first_name' => 'Unique',
            'last_name' => 'Person',
            'dob' => '2004-11-11',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        Livewire::test(StudentActivation::class)
            ->set('student_code', 'MTU-26-00102')
            ->set('dob', '2004-11-11')
            ->set('email', $this->admin->email) // Duplicate email
            ->set('password', 'SecretPass#123')
            ->set('password_confirmation', 'SecretPass#123')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertHasErrors(['email']);
    }

    public function test_admin_can_provision_student_login_from_registration_manager(): void
    {
        $unlinkedStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'MTU-26-00103',
            'user_id' => null,
            'first_name' => 'Katherine',
            'last_name' => 'Johnson',
            'dob' => '2004-08-26',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->call('openProvisionModal', $unlinkedStudent->id)
            ->assertSet('showProvisionModal', true)
            ->set('provisionEmail', 'katherine.johnson@metrotech.edu')
            ->set('provisionPassword', 'NasaOrbit#2026')
            ->call('confirmProvisionLogin')
            ->assertSet('showProvisionModal', false);

        $unlinkedStudent->refresh();
        $this->assertNotNull($unlinkedStudent->user_id);

        /** @var User $provisionedUser */
        $provisionedUser = User::find($unlinkedStudent->user_id);
        $this->assertEquals('katherine.johnson@metrotech.edu', $provisionedUser->email);
        $this->assertTrue($provisionedUser->hasRole(RoleName::Student->value));
    }

    public function test_multi_tenancy_isolation_prevents_cross_institution_student_activation(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Other Campus',
            'slug' => 'other-campus',
            'code' => 'OC',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignStudent = Student::create([
            'institution_id' => $otherInstitution->id,
            'student_code' => 'OC-26-00001',
            'user_id' => null,
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'dob' => '2005-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        // Current context is still $this->institution
        Livewire::test(StudentActivation::class)
            ->set('student_code', 'OC-26-00001')
            ->set('dob', '2005-01-01')
            ->set('email', 'foreign@metrotech.edu')
            ->set('password', 'SecretPass#123')
            ->set('password_confirmation', 'SecretPass#123')
            ->set('terms_agreed', true)
            ->call('activate')
            ->assertHasErrors(['student_code']);
    }
}
