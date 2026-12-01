<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Livewire\Student\StudentDashboard;
use App\Livewire\Student\StudentProfile;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentStatusLog;
use App\Models\User;
use App\Notifications\StudentStatusChangedNotification;
use App\Services\FreeCardService;
use App\Services\InstitutionContext;
use App\Services\QrService;
use App\Services\StudentStatusService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StudentStatusMachineTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $teacher;

    private User $guardianUser;

    private User $studentUser;

    private Student $student;

    private SchoolClass $schoolClass;

    private string $qrPayload;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Royal Academy',
            'slug' => 'royal-academy',
            'code' => 'RA',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Principal Skinner',
            'email' => 'principal@royal.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dr. Emmett Brown',
            'email' => 'doc@royal.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->guardianUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Lorraine McFly',
            'email' => 'lorraine@royal.edu',
            'status' => 'active',
        ]);
        $this->guardianUser->assignRole(RoleName::Parent->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Marty McFly',
            'email' => 'marty@royal.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'RA-26-00001',
            'user_id' => $this->studentUser->id,
            'first_name' => 'Marty',
            'last_name' => 'McFly',
            'dob' => '2006-06-12',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->guardianUser->id,
            'relationship' => 'mother',
        ]);
        $this->student->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Temporal Physics 101',
            'subject' => 'Physics',
            'fee_amount' => 15000,
        ]);

        $this->student->classes()->attach($this->schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $tokenResult = app(QrService::class)->generateToken($this->student, $this->admin);
        $this->qrPayload = $tokenResult['payload'];
    }

    public function test_student_status_enum_enforces_lifecycle_transitions(): void
    {
        $this->assertTrue(StudentStatus::Registered->canTransitionTo(StudentStatus::Active));
        $this->assertTrue(StudentStatus::Registered->canTransitionTo(StudentStatus::Suspended));
        $this->assertTrue(StudentStatus::Registered->canTransitionTo(StudentStatus::Left));

        $this->assertTrue(StudentStatus::Active->canTransitionTo(StudentStatus::Suspended));
        $this->assertTrue(StudentStatus::Active->canTransitionTo(StudentStatus::Left));
        $this->assertFalse(StudentStatus::Active->canTransitionTo(StudentStatus::Active));
        $this->assertFalse(StudentStatus::Active->canTransitionTo(StudentStatus::Registered));

        $this->assertTrue(StudentStatus::Suspended->canTransitionTo(StudentStatus::Active));
        $this->assertTrue(StudentStatus::Suspended->canTransitionTo(StudentStatus::Left));
        $this->assertFalse(StudentStatus::Suspended->canTransitionTo(StudentStatus::Suspended));

        // Terminal states cannot transition
        $this->assertTrue(StudentStatus::Left->isTerminal());
        $this->assertFalse(StudentStatus::Left->canTransitionTo(StudentStatus::Active));
        $this->assertFalse(StudentStatus::Left->canTransitionTo(StudentStatus::Suspended));
        $this->assertEmpty(StudentStatus::Left->allowedTransitions());
    }

    public function test_admin_can_activate_suspend_and_reactivate_student_with_audit_trail(): void
    {
        Notification::fake();

        $service = app(StudentStatusService::class);

        // 1. Registered -> Active
        $student = $service->activate($this->student, 'Initial tuition fee verified', $this->admin);
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertSame('Initial tuition fee verified', $student->status_reason);
        $this->assertSame($this->admin->id, $student->status_changed_by);
        $this->assertNotNull($student->status_changed_at);

        // 2. Active -> Suspended
        $student = $service->suspend($student, 'Repeated disciplinary infractions', $this->admin);
        $this->assertSame(StudentStatus::Suspended, $student->status);
        $this->assertNotNull($student->suspended_at);
        $this->assertSame(UserStatus::Suspended->value, $this->studentUser->fresh()->status);

        // QR scanning is immediately rejected for suspended student
        $qrService = app(QrService::class);
        $this->assertNull($qrService->resolveStudentFromPayload($this->qrPayload, $this->institution->id));
        $validation = $qrService->validatePayload($this->qrPayload, $this->institution->id);
        $this->assertSame('revoked', $validation['status']);
        $this->assertStringContainsString('Suspended', $validation['message']);

        // 3. Suspended -> Active (Reactivation)
        $student = $service->activate($student, 'Suspension lifted after parent conference', $this->admin);
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertNull($student->suspended_at);
        $this->assertSame(UserStatus::Active->value, $this->studentUser->fresh()->status);

        // QR scanning resumes working after reactivation
        $resolved = $qrService->resolveStudentFromPayload($this->qrPayload, $this->institution->id);
        $this->assertSame($this->student->id, $resolved?->id);

        // Verify StudentStatusLog entries recorded all 3 transitions
        $logs = StudentStatusLog::where('student_id', $this->student->id)->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(StudentStatus::Registered, $logs[0]->from_status);
        $this->assertSame(StudentStatus::Active, $logs[0]->to_status);
        $this->assertSame(StudentStatus::Active, $logs[1]->from_status);
        $this->assertSame(StudentStatus::Suspended, $logs[1]->to_status);
        $this->assertSame(StudentStatus::Suspended, $logs[2]->from_status);
        $this->assertSame(StudentStatus::Active, $logs[2]->to_status);

        // Verify central Spatie Activitylog entries
        $auditCount = Activity::where('event', 'student.status_changed')
            ->where('subject_id', $this->student->id)
            ->count();
        $this->assertSame(3, $auditCount);

        // Verify notifications sent to student and guardian
        Notification::assertSentTo($this->studentUser, StudentStatusChangedNotification::class);
        Notification::assertSentTo($this->guardianUser, StudentStatusChangedNotification::class);
    }

    public function test_marking_student_as_left_enforces_terminal_cleanup_and_revocations(): void
    {
        Notification::fake();

        // Grant a free card first to ensure it also gets revoked on Left
        $freeCard = app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Merit Scholarship',
            'starts_on' => now(),
        ], $this->admin);

        // Student is now Active; transition to Left
        $statusService = app(StudentStatusService::class);
        $student = $statusService->markLeft($this->student->fresh(), 'Transferred to Hill Valley High', $this->admin);

        $this->assertSame(StudentStatus::Left, $student->status);
        $this->assertNotNull($student->left_at);
        $this->assertTrue($student->hasLeft());

        // 1. Linked dedicated student user deactivated
        $this->assertSame(UserStatus::Deactivated->value, $this->studentUser->fresh()->status);

        // 2. Active class enrollments dropped
        $enrollment = Enrollment::where('student_id', $this->student->id)
            ->where('class_id', $this->schoolClass->id)
            ->first();
        $this->assertSame(EnrollmentStatus::Dropped, $enrollment?->status);
        $this->assertNotNull($enrollment?->dropped_at);

        // 3. Active FreeCard revoked
        $this->assertSame(FreeCardStatus::Revoked, $freeCard->fresh()->status);

        // 4. Active QR pass permanently revoked
        $this->assertNull($student->activeToken);
        $this->assertNull(app(QrService::class)->resolveStudentFromPayload($this->qrPayload, $this->institution->id));

        // 5. Further transitions out of terminal Left state throw InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $statusService->activate($student, 'Attempted invalid reactivation', $this->admin);
    }

    public function test_transition_requires_non_empty_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(StudentStatusService::class)->suspend($this->student, '   ', $this->admin);
    }

    public function test_student_dashboard_displays_restricted_banner_when_suspended(): void
    {
        app(StudentStatusService::class)->suspend($this->student, 'Library fine unresolved', $this->admin);

        Livewire::actingAs($this->studentUser)
            ->test(StudentDashboard::class)
            ->assertSee(__('Student Access Temporarily Suspended'))
            ->assertSee('Library fine unresolved')
            ->assertDontSee('Tap to Zoom Pass');
    }

    public function test_only_admins_can_change_student_status(): void
    {
        $this->assertTrue($this->admin->can('changeStatus', $this->student));
        $this->assertFalse($this->teacher->can('changeStatus', $this->student));
        $this->assertFalse($this->guardianUser->can('changeStatus', $this->student));
        $this->assertFalse($this->studentUser->can('changeStatus', $this->student));
    }

    public function test_cross_institution_admin_cannot_change_foreign_student_status(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Rival Academy',
            'slug' => 'rival-academy',
            'code' => 'RVA',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Admin',
            'email' => 'admin@rival.edu',
            'status' => 'active',
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $this->assertFalse($foreignAdmin->can('changeStatus', $this->student));
    }

    public function test_livewire_registration_manager_status_modal_transitions_student(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->set('tab', 'students')
            ->call('openStatusModal', $this->student->id, 'suspended')
            ->assertSet('showStatusModal', true)
            ->assertSet('statusTarget', 'suspended')
            ->set('statusReason', 'Extended medical leave requested by family')
            ->call('confirmStatusChange')
            ->assertSet('showStatusModal', false)
            ->assertHasNoErrors();

        $this->student->refresh();
        $this->assertSame(StudentStatus::Suspended, $this->student->status);
        $this->assertSame('Extended medical leave requested by family', $this->student->status_reason);
    }

    public function test_livewire_student_profile_status_modal_transitions_student_and_renders_timeline(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->call('openStatusModal', 'active')
            ->assertSet('showStatusModal', true)
            ->set('statusReason', 'Confirmed fee clearance by bursar')
            ->call('confirmStatusChange')
            ->assertSet('showStatusModal', false)
            ->set('tab', 'history')
            ->assertSee(__('Student Lifecycle Status Audit (§5.3)'))
            ->assertSee('Confirmed fee clearance by bursar');

        $this->assertSame(StudentStatus::Active, $this->student->fresh()->status);
    }

    public function test_multi_role_user_is_not_suspended_when_linked_student_suspended(): void
    {
        // Give studentUser an extra Teacher role to simulate multi-role user
        $this->studentUser->assignRole(RoleName::Teacher->value);

        app(StudentStatusService::class)->suspend($this->student, 'Disciplinary suspension', $this->admin);

        // Student record suspended, but multi-role User remains active so staff/parent access is preserved
        $this->assertSame(StudentStatus::Suspended, $this->student->fresh()->status);
        $this->assertSame(UserStatus::Active->value, $this->studentUser->fresh()->status);
    }
}
