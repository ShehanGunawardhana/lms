<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Finance\PaymentVerificationQueue;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PaymentApprovedNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Services\AttendanceService;
use App\Services\InstitutionContext;
use App\Services\PaymentSlipService;
use App\Services\PaymentVerificationService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PaymentVerificationQueueTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private User $studentUser;

    private User $parentUser;

    private Student $student;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private Payment $pendingPayment;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:30:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'code' => 'ASI',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Finance Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Desk Cashier',
            'email' => 'cashier@apex.edu',
            'status' => 'active',
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Curie',
            'email' => 'curie@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Student',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Marie Parent',
            'email' => 'marie@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'Mother',
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $this->student->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Mother',
            'is_primary' => true,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Applied Physics',
            'subject' => 'Physics',
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Organic Chemistry',
            'subject' => 'Chemistry',
            'fee_amount' => 3500.00,
            'status' => 'active',
        ]);

        $this->physicsClass->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->chemistryClass->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);

        $slipService = app(PaymentSlipService::class);
        $this->pendingPayment = $slipService->submitSlip(
            student: $this->student,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('physics-slip.pdf', "%PDF-1.4\nSlip Payload\n%%EOF"),
            referenceNo: 'BOC-99881',
            actor: $this->studentUser,
        );
    }

    public function test_route_authorization_allows_cashier_and_admin_and_blocks_student_and_teacher(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('finance.payments'))
            ->assertOk()
            ->assertSee('Cashier &amp; Finance Desk', false)
            ->assertSee('Ada Lovelace')
            ->assertSee('BOC-99881');

        $this->actingAs($this->admin)
            ->get(route('cashier.dashboard'))
            ->assertOk()
            ->assertSee('Applied Physics');

        $this->actingAs($this->studentUser)
            ->get(route('finance.payments'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('finance.payments'))
            ->assertForbidden();
    }

    public function test_cashier_approves_payment_slip_updates_clearance_logs_audit_and_notifies_student_and_parent(): void
    {
        Notification::fake();

        $attendanceService = app(AttendanceService::class);
        $this->assertFalse($attendanceService->hasClearedFeeForClassMonth(
            $this->student,
            $this->physicsClass,
            Carbon::parse('2026-12-02')
        ));

        Livewire::actingAs($this->cashier)
            ->test(PaymentVerificationQueue::class)
            ->call('openReviewModal', $this->pendingPayment->id)
            ->assertSet('showReviewModal', true)
            ->set('reviewNote', 'Verified against BOC statement')
            ->call('approvePayment')
            ->assertHasNoErrors()
            ->assertSet('showReviewModal', false);

        $fresh = $this->pendingPayment->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(PaymentStatus::Paid, $fresh->status);
        $this->assertSame($this->cashier->id, $fresh->reviewed_by);
        $this->assertNotNull($fresh->reviewed_at);
        $this->assertNull($fresh->reject_reason);
        $this->assertStringContainsString('Verified against BOC statement', (string) $fresh->notes);

        // Attendance fee gate should now clear automatically for this student/class/month
        $this->assertTrue($attendanceService->hasClearedFeeForClassMonth(
            $this->student,
            $this->physicsClass,
            Carbon::parse('2026-12-02')
        ));

        Notification::assertSentTo($this->studentUser, PaymentApprovedNotification::class);
        Notification::assertSentTo($this->parentUser, PaymentApprovedNotification::class);
        Notification::assertCount(2);

        $this->assertTrue(
            Activity::where('event', 'payment.approved')
                ->where('subject_id', $this->pendingPayment->id)
                ->exists()
        );
    }

    public function test_rejection_requires_mandatory_reason_updates_status_logs_audit_and_notifies_payer(): void
    {
        Notification::fake();

        Livewire::actingAs($this->admin)
            ->test(PaymentVerificationQueue::class)
            ->call('openReviewModal', $this->pendingPayment->id)
            ->set('rejectReason', '')
            ->call('rejectPayment')
            ->assertHasErrors(['rejectReason'])
            ->set('rejectReason', 'Slip image shows partial amount only; transfer ref does not match.')
            ->call('rejectPayment')
            ->assertHasNoErrors()
            ->assertSet('showReviewModal', false);

        $fresh = $this->pendingPayment->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(PaymentStatus::Rejected, $fresh->status);
        $this->assertSame($this->admin->id, $fresh->reviewed_by);
        $this->assertNotNull($fresh->reviewed_at);
        $this->assertSame('Slip image shows partial amount only; transfer ref does not match.', $fresh->reject_reason);

        Notification::assertSentTo($this->studentUser, PaymentRejectedNotification::class, function (PaymentRejectedNotification $notification): bool {
            $data = $notification->toDatabase($this->studentUser);

            return str_contains((string) $data['message'], 'Slip image shows partial amount only');
        });
        Notification::assertSentTo($this->parentUser, PaymentRejectedNotification::class);

        $this->assertTrue(
            Activity::where('event', 'payment.rejected')
                ->where('subject_id', $this->pendingPayment->id)
                ->exists()
        );
    }

    public function test_queue_tabs_search_class_month_filters_and_state_transition_guards(): void
    {
        Notification::fake();

        $slipService = app(PaymentSlipService::class);
        $chemPayment = $slipService->submitSlip(
            student: $this->student,
            schoolClass: $this->chemistryClass,
            month: '2026-11',
            file: UploadedFile::fake()->createWithContent('chem-nov.pdf', "%PDF-1.4\nChem Slip Payload\n%%EOF"),
            referenceNo: 'HNB-55110',
            actor: $this->studentUser,
        );

        // Approve Physics slip via quick action button
        Livewire::actingAs($this->cashier)
            ->test(PaymentVerificationQueue::class)
            ->set('classId', $this->physicsClass->id)
            ->assertSee('BOC-99881')
            ->assertDontSee('HNB-55110')
            ->call('approvePayment', $this->pendingPayment->id)
            ->assertDontSee('BOC-99881') // Moved out of Pending tab
            ->call('setStatusTab', 'approved')
            ->assertSee('BOC-99881')
            ->call('resetFilters')
            ->call('setStatusTab', 'pending')
            ->set('search', 'HNB-55110')
            ->assertSee('Organic Chemistry')
            ->assertSee('November 2026');

        // Re-approving an already approved payment throws InvalidArgumentException
        $verificationService = app(PaymentVerificationService::class);
        try {
            $verificationService->approve($this->pendingPayment->fresh(), $this->cashier);
            $this->fail('Expected exception when re-approving an already approved payment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Only pending', $e->getMessage());
        }

        // Rejecting with empty reason in service throws InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $verificationService->reject($chemPayment, $this->cashier, '   ');
    }

    public function test_verification_queue_enforces_strict_multi_tenancy_isolation(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Quantum Prep',
            'slug' => 'quantum-prep',
            'code' => 'QPR',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $foreignCashier = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Cashier',
            'email' => 'cashier@quantum.edu',
            'status' => 'active',
        ]);
        $foreignCashier->assignRole(RoleName::Cashier->value);

        // Foreign cashier sees 0 slips from Institution A
        Livewire::actingAs($foreignCashier)
            ->test(PaymentVerificationQueue::class)
            ->assertDontSee('BOC-99881')
            ->assertDontSee('Ada Lovelace');

        // Service rejects cross-institution review attempt
        $verificationService = app(PaymentVerificationService::class);
        $this->expectException(InvalidArgumentException::class);
        $verificationService->approve($this->pendingPayment, $foreignCashier);
    }
}
