<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\RoleName;
use App\Livewire\Teacher\LecturerApplicationQueue;
use App\Models\Application;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\ApplicationApprovedNotification;
use App\Notifications\ApplicationRejectedNotification;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LecturerApplicationReviewTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $lecturer;

    private User $otherLecturer;

    private User $admin;

    private SchoolClass $classA;

    private SchoolClass $classB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Institute of Science',
            'slug' => 'apex-science',
            'code' => 'APEX',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        // Primary Lecturer
        $this->lecturer = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dr. Aruna Perera',
            'email' => 'aruna@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->lecturer->assignRole(RoleName::Teacher->value);

        // Secondary Lecturer
        $this->otherLecturer = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Kamal Jayasinghe',
            'email' => 'kamal@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherLecturer->assignRole(RoleName::Teacher->value);

        // Admin User
        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Admissions Registrar',
            'email' => 'registrar@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        // Classes for both lecturers
        $this->classA = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->lecturer->id,
            'title' => 'Advanced Level Combined Mathematics 2027',
            'status' => 'active',
            'capacity' => 120,
            'monthly_fee' => 4500.00,
        ]);

        $this->classB = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->otherLecturer->id,
            'title' => 'Advanced Level Physics 2027',
            'status' => 'active',
            'capacity' => 100,
            'monthly_fee' => 4000.00,
        ]);
    }

    public function test_guest_cannot_access_applications_queue(): void
    {
        $response = $this->get(route('teacher.applications.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_student_cannot_access_applications_queue(): void
    {
        $student = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $student->assignRole(RoleName::Student->value);

        $response = $this->actingAs($student)->get(route('teacher.applications.index'));
        $response->assertForbidden();
    }

    public function test_lecturer_can_render_applications_queue_scoped_to_their_classes(): void
    {
        $appA = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0001',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Naveen',
            'student_last_name' => 'Bandara',
            'student_email' => 'naveen@example.com',
            'student_phone' => '+94711223344',
            'guardian_name' => 'Sunil Bandara',
            'guardian_relationship' => 'father',
            'guardian_phone' => '+94770011223',
        ]);

        $appB = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classB->id,
            'application_number' => 'APP-202611-0002',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Kasun',
            'student_last_name' => 'Silva',
            'student_email' => 'kasun@example.com',
            'student_phone' => '+94719988776',
            'guardian_name' => 'Gamini Silva',
            'guardian_relationship' => 'father',
            'guardian_phone' => '+94779988776',
        ]);

        $this->actingAs($this->lecturer);

        Livewire::test(LecturerApplicationQueue::class)
            ->assertOk()
            ->assertSee('APP-202611-0001')
            ->assertSee('Naveen Bandara')
            ->assertDontSee('APP-202611-0002')
            ->assertDontSee('Kasun Silva');
    }

    public function test_admin_can_view_applications_across_all_classes(): void
    {
        Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0001',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Naveen',
            'student_last_name' => 'Bandara',
            'guardian_name' => 'Sunil Bandara',
            'guardian_phone' => '+94770011223',
        ]);

        Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classB->id,
            'application_number' => 'APP-202611-0002',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Kasun',
            'student_last_name' => 'Silva',
            'guardian_name' => 'Gamini Silva',
            'guardian_phone' => '+94779988776',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(LecturerApplicationQueue::class)
            ->assertOk()
            ->assertSee('APP-202611-0001')
            ->assertSee('Naveen Bandara')
            ->assertSee('APP-202611-0002')
            ->assertSee('Kasun Silva');
    }

    public function test_lecturer_can_view_applicant_dossier(): void
    {
        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0001',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Sanuka',
            'student_last_name' => 'Wickrama',
            'student_email' => 'sanuka@example.com',
            'student_phone' => '+94771234567',
            'student_dob' => '2008-05-14',
            'student_gender' => 'male',
            'student_address' => '45 Flower Road, Colombo 07',
            'previous_school' => 'Royal College Colombo',
            'guardian_name' => 'Anura Wickrama',
            'guardian_relationship' => 'father',
            'guardian_phone' => '+94779876543',
            'guardian_email' => 'anura@example.com',
            'emergency_contact_name' => 'Malkanthi Wickrama',
            'emergency_contact_phone' => '+94773344556',
            'medical_notes' => 'Mild asthma; carries inhaler',
            'notes' => 'Keen to join the physical classroom batch for 2027.',
        ]);

        $this->actingAs($this->lecturer);

        Livewire::test(LecturerApplicationQueue::class)
            ->call('viewApplication', $app->id)
            ->assertSet('showDetailModal', true)
            ->assertSet('selectedApplicationId', $app->id)
            ->assertSee('Sanuka Wickrama')
            ->assertSee('Royal College Colombo')
            ->assertSee('Mild asthma; carries inhaler')
            ->assertSee('Keen to join the physical classroom batch for 2027.')
            ->call('closeDetailModal')
            ->assertSet('showDetailModal', false);
    }

    public function test_lecturer_can_approve_application_with_remarks_and_audit(): void
    {
        Notification::fake();

        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0005',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Dilini',
            'student_last_name' => 'Fernando',
            'student_email' => 'dilini@example.com',
            'student_phone' => '+94715566778',
            'guardian_name' => 'Kanthi Fernando',
            'guardian_relationship' => 'mother',
            'guardian_phone' => '+94771122334',
            'guardian_email' => 'kanthi@example.com',
        ]);

        $this->actingAs($this->lecturer);

        Livewire::test(LecturerApplicationQueue::class)
            ->call('openApproveModal', $app->id)
            ->assertSet('showApproveModal', true)
            ->set('approvalNotes', 'Welcome to Combined Maths. Please attend Session 1 on Saturday.')
            ->call('approve')
            ->assertSet('showApproveModal', false)
            ->assertSee('approved');

        $app->refresh();
        $this->assertSame(ApplicationStatus::LecturerApproved, $app->status);
        $this->assertSame($this->lecturer->id, $app->decided_by);
        $this->assertNotNull($app->decided_at);
        $this->assertSame('Welcome to Combined Maths. Please attend Session 1 on Saturday.', $app->decision_reason);

        // Verify notification was dispatched to guardian/student
        Notification::assertSentOnDemand(ApplicationApprovedNotification::class);

        // Verify audit log
        $activity = Activity::where('event', 'application.lecturer_approved')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->lecturer->id, $activity->causer_id);
        $this->assertStringContainsString('APP-202611-0005', (string) $activity->description);
    }

    public function test_lecturer_cannot_reject_application_without_a_reason(): void
    {
        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0006',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Chathura',
            'student_last_name' => 'Perera',
            'guardian_name' => 'Sunil Perera',
            'guardian_phone' => '+94778899001',
        ]);

        $this->actingAs($this->lecturer);

        Livewire::test(LecturerApplicationQueue::class)
            ->call('openRejectModal', $app->id)
            ->assertSet('showRejectModal', true)
            ->set('rejectionReason', '')
            ->call('reject')
            ->assertHasErrors(['rejectionReason' => 'required']);

        $app->refresh();
        $this->assertSame(ApplicationStatus::Applied, $app->status);
    }

    public function test_lecturer_can_reject_application_with_mandatory_reason_and_audit(): void
    {
        Notification::fake();

        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0007',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Praveen',
            'student_last_name' => 'De Silva',
            'student_email' => 'praveen@example.com',
            'guardian_name' => 'Nimal De Silva',
            'guardian_phone' => '+94776655443',
            'guardian_email' => 'nimal@example.com',
        ]);

        $this->actingAs($this->lecturer);

        $rejectionReason = 'The physical classroom capacity for the 2027 Combined Maths batch is full. We encourage applying for the online live-stream batch.';

        Livewire::test(LecturerApplicationQueue::class)
            ->call('openRejectModal', $app->id)
            ->assertSet('showRejectModal', true)
            ->set('rejectionReason', $rejectionReason)
            ->call('reject')
            ->assertSet('showRejectModal', false)
            ->assertSee('rejected');

        $app->refresh();
        $this->assertSame(ApplicationStatus::Rejected, $app->status);
        $this->assertSame($this->lecturer->id, $app->decided_by);
        $this->assertNotNull($app->decided_at);
        $this->assertSame($rejectionReason, $app->decision_reason);

        // Verify rejection notification was dispatched
        Notification::assertSentOnDemand(ApplicationRejectedNotification::class);

        // Verify audit log
        $activity = Activity::where('event', 'application.rejected')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->lecturer->id, $activity->causer_id);
        $this->assertStringContainsString('APP-202611-0007', (string) $activity->description);
    }

    public function test_lecturer_cannot_view_or_decide_on_another_lecturers_application(): void
    {
        // Application belongs to classB (otherLecturer)
        $app = Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classB->id,
            'application_number' => 'APP-202611-0008',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Ravindu',
            'student_last_name' => 'Wijesinghe',
            'guardian_name' => 'Lalith Wijesinghe',
            'guardian_phone' => '+94771199882',
        ]);

        $this->actingAs($this->lecturer);

        // Attempting to view should abort 403
        Livewire::test(LecturerApplicationQueue::class)
            ->call('viewApplication', $app->id)
            ->assertStatus(403);

        // Attempting to approve should abort 403
        Livewire::test(LecturerApplicationQueue::class)
            ->call('approve', $app->id)
            ->assertStatus(403);

        // Attempting to reject should abort 403
        Livewire::test(LecturerApplicationQueue::class)
            ->set('rejectionReason', 'Not allowed')
            ->call('reject', $app->id)
            ->assertStatus(403);

        // Status should remain unchanged
        $app->refresh();
        $this->assertSame(ApplicationStatus::Applied, $app->status);
    }

    public function test_multi_institution_isolation_prevents_cross_tenant_application_access(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Southern College',
            'slug' => 'southern-college',
            'code' => 'SC',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $otherClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'teacher_id' => $this->lecturer->id,
            'title' => 'Biology 2027',
            'status' => 'active',
        ]);

        $foreignApp = Application::create([
            'institution_id' => $otherInstitution->id,
            'class_id' => $otherClass->id,
            'application_number' => 'APP-202611-9999',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Foreign',
            'student_last_name' => 'Student',
            'guardian_name' => 'Foreign Guardian',
            'guardian_phone' => '+94770000000',
        ]);

        $this->actingAs($this->lecturer);

        // Cannot view foreign tenant application (404)
        Livewire::test(LecturerApplicationQueue::class)
            ->call('viewApplication', $foreignApp->id)
            ->assertStatus(404);
    }

    public function test_search_and_status_filtering_works_correctly(): void
    {
        Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0010',
            'status' => ApplicationStatus::Applied,
            'student_first_name' => 'Tharindu',
            'student_last_name' => 'Kulathunga',
            'guardian_name' => 'Nihal Kulathunga',
            'guardian_phone' => '+94774433221',
        ]);

        Application::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'application_number' => 'APP-202611-0011',
            'status' => ApplicationStatus::LecturerApproved,
            'student_first_name' => 'Achala',
            'student_last_name' => 'Samaraweera',
            'guardian_name' => 'Saman Samaraweera',
            'guardian_phone' => '+94771144778',
        ]);

        $this->actingAs($this->lecturer);

        // Default filter 'applied' shows only applied
        Livewire::test(LecturerApplicationQueue::class)
            ->assertSee('Tharindu')
            ->assertDontSee('Achala')
            // Switch to lecturer_approved
            ->set('statusFilter', 'lecturer_approved')
            ->assertSee('Achala')
            ->assertDontSee('Tharindu')
            // Search filter
            ->set('statusFilter', 'all')
            ->set('search', 'Kulathunga')
            ->assertSee('Tharindu')
            ->assertDontSee('Achala');
    }
}
