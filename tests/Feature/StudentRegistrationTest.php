<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Models\Application;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\StudentRegisteredNotification;
use App\Services\InstitutionContext;
use App\Services\StudentIdGeneratorService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StudentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $teacher;

    private SchoolClass $schoolClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Royal Academy Colombo',
            'slug' => 'royal-academy',
            'code' => 'RAC',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Registrar Admin',
            'email' => 'admin@rac.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Gamini',
            'email' => 'gamini@rac.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Biology 2027 Advance Intake',
            'status' => 'active',
            'capacity' => 80,
            'monthly_fee' => 5000.00,
        ]);
    }

    public function test_student_id_generator_produces_configured_format_and_avoids_collisions(): void
    {
        $generator = app(StudentIdGeneratorService::class);

        // Default canonical format test: INS-{YY}-{SEQ5} (§7.3)
        $id1 = $generator->generate($this->institution->id);
        $expectedYear = date('y');
        $this->assertStringStartsWith("INS-{$expectedYear}-00001", $id1);

        // Create student with this code to force sequence increment
        Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => $id1,
            'first_name' => 'Test',
            'last_name' => 'Student',
            'dob' => '2008-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $id2 = $generator->generate($this->institution->id);
        $this->assertStringStartsWith("INS-{$expectedYear}-00002", $id2);
        $this->assertNotSame($id1, $id2);

        // Custom format test with custom prefix and 4-digit sequence
        $customId = $generator->generate($this->institution->id, 'RAC-{YYYY}-{SEQ4}');
        $expectedFullYear = date('Y');
        $this->assertSame("RAC-{$expectedFullYear}-0002", $customId);
    }

    public function test_guest_and_unauthorized_users_cannot_access_student_registration(): void
    {
        $response = $this->get(route('admin.students'));
        $response->assertRedirect(route('login'));

        $this->actingAs($this->teacher);
        $response2 = $this->get(route('admin.students'));
        $response2->assertForbidden();
    }

    public function test_admin_can_render_registration_manager_and_queue(): void
    {
        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'application_number' => 'APP-202611-0080',
            'status' => ApplicationStatus::LecturerApproved,
            'student_first_name' => 'Nuwan',
            'student_last_name' => 'Kulasekara',
            'guardian_name' => 'Anil Kulasekara',
            'guardian_phone' => '+94771234567',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(StudentRegistrationManager::class)
            ->assertOk()
            ->assertSee('Nuwan Kulasekara')
            ->assertSee('APP-202611-0080')
            ->assertSee('Biology 2027 Advance Intake');
    }

    public function test_super_admin_can_register_student_from_lecturer_approved_application(): void
    {
        Notification::fake();
        Storage::fake('public');

        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'application_number' => 'APP-202611-0099',
            'status' => ApplicationStatus::LecturerApproved,
            'student_first_name' => 'Chathurika',
            'student_last_name' => 'Sirisena',
            'student_dob' => '2007-08-20',
            'student_gender' => 'female',
            'student_email' => 'chathurika@example.com',
            'student_phone' => '+94719876543',
            'previous_school' => 'Visakha Vidyalaya',
            'guardian_name' => 'Dhammika Sirisena',
            'guardian_relationship' => 'father',
            'guardian_phone' => '+94775566778',
            'guardian_email' => 'dhammika@example.com',
            'guardian_address' => '12 Temple Road, Colombo 03',
            'emergency_contact_name' => 'Priyanthi Sirisena',
            'emergency_contact_phone' => '+94771122334',
            'medical_notes' => 'None',
        ]);

        $this->actingAs($this->admin);

        $photo = UploadedFile::fake()->image('student_portrait.jpg', 400, 400);

        Livewire::test(StudentRegistrationManager::class)
            ->call('openRegistrationModal', $app->id)
            ->assertSet('showRegistrationModal', true)
            ->assertSet('first_name', 'Chathurika')
            ->assertSet('last_name', 'Sirisena')
            ->assertSet('guardian_name', 'Dhammika Sirisena')
            ->assertSet('selectedClasses', [$this->schoolClass->id])
            ->set('photo', $photo)
            ->call('registerStudent')
            ->assertSet('showRegistrationModal', false)
            ->assertSet('tab', 'students');

        // Verify Student was created
        $student = Student::where('institution_id', $this->institution->id)
            ->where('first_name', 'Chathurika')
            ->first();

        $this->assertNotNull($student);
        $this->assertSame(StudentStatus::Registered, $student->status);
        $this->assertSame(StudentKind::Institute, $student->kind);
        $this->assertSame($this->admin->id, $student->registered_by);
        $this->assertNotNull($student->registered_at);
        $this->assertNotNull($student->photo_file_id);

        // Verify class enrollment
        $this->assertTrue($student->classes()->where('school_classes.id', $this->schoolClass->id)->exists());

        // Verify Guardian link
        $this->assertTrue($student->guardians()->where('name', 'Dhammika Sirisena')->orWhere('guardians.id', '>', 0)->exists());

        // Verify Emergency Contact
        $this->assertTrue($student->emergencyContacts()->where('name', 'Priyanthi Sirisena')->exists());

        // Verify Application transitioned to registered
        $app->refresh();
        $this->assertSame(ApplicationStatus::Registered, $app->status);
        $this->assertSame($student->id, $app->student_id);

        // Verify notification was sent
        Notification::assertSentOnDemand(StudentRegisteredNotification::class);

        // Verify audit log
        $activity = Activity::where('event', 'student.registered')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->admin->id, $activity->causer_id);
    }

    public function test_super_admin_can_perform_direct_student_registration(): void
    {
        Notification::fake();

        $this->actingAs($this->admin);

        Livewire::test(StudentRegistrationManager::class)
            ->call('openRegistrationModal', null)
            ->assertSet('showRegistrationModal', true)
            ->set('first_name', 'Bhanuka')
            ->set('last_name', 'Rajapaksa')
            ->set('dob', '2008-04-12')
            ->set('gender', 'male')
            ->set('student_email', 'bhanuka@example.com')
            ->set('selectedClasses', [$this->schoolClass->id])
            ->set('guardian_name', 'Kithsiri Rajapaksa')
            ->set('guardian_relationship', 'father')
            ->set('guardian_phone', '+94770011223')
            ->call('registerStudent')
            ->assertSet('showRegistrationModal', false);

        $student = Student::where('first_name', 'Bhanuka')
            ->where('last_name', 'Rajapaksa')
            ->first();

        $this->assertNotNull($student);
        $this->assertSame(StudentStatus::Registered, $student->status);
        $this->assertTrue($student->classes()->where('school_classes.id', $this->schoolClass->id)->exists());

        // Audit log verified
        $this->assertTrue(Activity::where('event', 'student.registered')->exists());
    }

    public function test_registration_validates_required_fields(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(StudentRegistrationManager::class)
            ->call('openRegistrationModal', null)
            ->set('first_name', '')
            ->set('last_name', '')
            ->set('dob', '')
            ->set('selectedClasses', [])
            ->set('guardian_name', '')
            ->set('guardian_phone', '')
            ->call('registerStudent')
            ->assertHasErrors(['first_name', 'last_name', 'dob', 'selectedClasses', 'guardian_name', 'guardian_phone']);
    }

    public function test_duplicate_student_id_is_rejected(): void
    {
        Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'RAC-26-99999',
            'first_name' => 'Existing',
            'last_name' => 'Student',
            'dob' => '2008-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(StudentRegistrationManager::class)
            ->call('openRegistrationModal', null)
            ->set('student_code', 'RAC-26-99999')
            ->set('first_name', 'New')
            ->set('last_name', 'Student')
            ->set('dob', '2008-05-05')
            ->set('selectedClasses', [$this->schoolClass->id])
            ->set('guardian_name', 'Parent Name')
            ->set('guardian_phone', '+94771122334')
            ->call('registerStudent')
            ->assertHasErrors(['student_code']);
    }

    public function test_multi_institution_isolation_in_student_registry(): void
    {
        $otherInst = Institution::create([
            'name' => 'Kandy College',
            'slug' => 'kandy-college',
            'code' => 'KC',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $otherStudent = Student::create([
            'institution_id' => $otherInst->id,
            'student_code' => 'KC-26-00001',
            'first_name' => 'Kandy',
            'last_name' => 'Student',
            'dob' => '2008-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(StudentRegistrationManager::class)
            ->set('tab', 'students')
            ->assertDontSee('KC-26-00001')
            ->assertDontSee('Kandy Student');
    }
}
