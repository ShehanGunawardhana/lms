<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\ReprintRequestStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\ReprintApprovalQueue;
use App\Livewire\Station\PrintingStation;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\ReprintRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use App\Services\PrintService;
use App\Services\QrService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReprintRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $otherAdmin;

    private User $printingStaff;

    private User $teacher;

    private User $studentUser;

    private Student $student;

    private SchoolClass $physicsClass;

    private LearningMaterial $material;

    private string $qrPayload;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 16:00:00', 'UTC'));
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
            'name' => 'Horizon Institute',
            'slug' => 'horizon',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Academic Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->otherAdmin = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Admin',
            'email' => 'admin@horizon.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherAdmin->assignRole(RoleName::Admin->value);

        $this->printingStaff = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Counter Operator',
            'email' => 'printer@apex.edu',
            'status' => 'active',
        ]);
        $this->printingStaff->assignRole(RoleName::PrintingStaff->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00901',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        /** @var QrService $qrService */
        $qrService = app(QrService::class);
        $this->qrPayload = $qrService->generateToken($this->student, $this->admin)['payload'];

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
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
            'reviewed_at' => now()->subHours(4),
        ]);

        /** @var LearningMaterialService $materialService */
        $materialService = app(LearningMaterialService::class);

        $this->material = $materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'December Wave Optics Tute',
            'kind' => MaterialKind::Note->value,
            'content' => 'Interference & diffraction patterns',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);
    }

    public function test_admin_reprints_route_rbac(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.reprints.index'))
            ->assertOk()
            ->assertSee('Reprint Approval Queue');

        $this->actingAs($this->printingStaff)
            ->get(route('admin.reprints.index'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('admin.reprints.index'))
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->get(route('admin.reprints.index'))
            ->assertForbidden();
    }

    public function test_end_to_end_reprint_request_admin_approval_and_single_use_counter_consumption(): void
    {
        $station = Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', $this->qrPayload)
            ->call('markPrinted', $this->material->id)
            ->assertSee('Request Reprint');

        /** @var PrintRecord $initialRecord */
        $initialRecord = PrintRecord::firstOrFail();

        // Validation rejects empty reason
        $station->call('openReprintModal', $initialRecord->id)
            ->assertSet('showReprintModal', true)
            ->set('reprintReason', '')
            ->call('submitReprintRequest')
            ->assertHasErrors(['reprintReason']);

        // Counter submits valid reprint reason -> pending status renders cleanly
        $station->set('reprintReason', 'Torn pages during counter stapling')
            ->call('submitReprintRequest')
            ->assertHasNoErrors()
            ->assertSet('showReprintModal', false)
            ->assertSee('Reprint request submitted for admin approval.')
            ->assertSee('Reprint Pending Approval')
            ->assertSee('Awaiting Admin Approval');

        /** @var ReprintRequest $reprintReq */
        $reprintReq = ReprintRequest::firstOrFail();
        $this->assertSame(ReprintRequestStatus::Pending, $reprintReq->status);
        $this->assertSame('Torn pages during counter stapling', $reprintReq->reason);

        // Admin views queue and approves single-use reprint allowance
        Livewire::actingAs($this->admin)
            ->test(ReprintApprovalQueue::class)
            ->assertSee('Ada Lovelace')
            ->assertSee('December Wave Optics Tute')
            ->assertSee('Torn pages during counter stapling')
            ->call('approveRequest', $reprintReq->id)
            ->assertSee('Approved single-use reprint allowance');

        $reprintReq->refresh();
        $this->assertSame(ReprintRequestStatus::Approved, $reprintReq->status);
        $this->assertNull($reprintReq->used_at);
        $this->assertSame($this->admin->id, (int) $reprintReq->approved_by);

        // Back at counter: item flips to "Reprint Approved (1 Copy)" with Mark printed enabled!
        $counterAfterApproval = Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', $this->qrPayload)
            ->assertSee('Reprint Approved (1 Copy)')
            ->assertSee('Mark printed');

        // Printing 1 extra copy consumes allowance and immediately re-locks!
        $counterAfterApproval->call('markPrinted', $this->material->id)
            ->assertSee('Marked printed:')
            ->assertSee('Request Reprint');

        $this->assertNotNull($reprintReq->fresh()->used_at);
        $this->assertSame(2, PrintRecord::where('student_id', $this->student->id)->count());

        // Attempting a third print without another approval fails cleanly
        $counterAfterApproval->call('markPrinted', $this->material->id)
            ->assertSee('Monthly print limit (1) already reached');

        $this->assertSame(2, PrintRecord::where('student_id', $this->student->id)->count());
    }

    public function test_rejection_workflow_and_multi_tenancy_isolation(): void
    {
        /** @var PrintService $printService */
        $printService = app(PrintService::class);

        $printRecord = $printService->markPrinted($this->student, $this->material, $this->printingStaff);
        $reprintReq = $printService->requestReprint($printRecord, $this->printingStaff, 'Lost copy in canteen');

        // Rejecting requires mandatory decision reason
        Livewire::actingAs($this->admin)
            ->test(ReprintApprovalQueue::class)
            ->call('openDecisionModal', $reprintReq->id, 'reject')
            ->assertSet('showDecisionModal', true)
            ->set('decisionNotes', '')
            ->call('submitDecision')
            ->assertHasErrors(['decisionNotes'])
            ->set('decisionNotes', 'Wait until end of week verification')
            ->call('submitDecision')
            ->assertHasNoErrors()
            ->set('statusFilter', 'rejected')
            ->assertSee('Wait until end of week verification');

        $this->assertSame(ReprintRequestStatus::Rejected, $reprintReq->fresh()->status);

        // Printing remains locked after rejection
        Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', $this->qrPayload)
            ->assertDontSee('Reprint Approved (1 Copy)')
            ->assertSee('Request Reprint');

        // Other institution admin cannot view or decide Apex's reprint request
        Livewire::actingAs($this->otherAdmin)
            ->test(ReprintApprovalQueue::class)
            ->assertDontSee('December Wave Optics Tute')
            ->call('approveRequest', $reprintReq->id)
            ->assertNotFound();
    }
}
