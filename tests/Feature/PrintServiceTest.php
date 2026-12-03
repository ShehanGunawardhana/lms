<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\ReprintRequestStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use App\Services\PrintService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PrintServiceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $printingStaff;

    private User $teacher;

    private User $otherInstitutionPrinter;

    private User $studentUserA;

    private User $studentUserB;

    private Student $studentA;

    private Student $studentB;

    private Student $otherInstitutionStudent;

    private SchoolClass $physicsClass;

    private SchoolClass $freeSeminarClass;

    private LearningMaterial $decPrintablePaid;

    private LearningMaterial $decPrintablePreview;

    private LearningMaterial $decPrintableSecondItem;

    private LearningMaterial $decNonPrintableItem;

    private LearningMaterial $novPrintableItem;

    private LearningMaterialService $materialService;

    private PrintService $printService;

    protected function setUp(): void
    {
        parent::setUp();

        // Within grace window (Dec 3 with fees.grace_days = 7) to verify unpaid students
        // CANNOT print even during grace or on preview materials (§7.7).
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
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
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->printingStaff = User::factory()->create([
            'institution_id' => $this->institution->id,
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

        $this->otherInstitutionPrinter = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'email' => 'printer@horizon.edu',
            'status' => 'active',
        ]);
        $this->otherInstitutionPrinter->assignRole(RoleName::PrintingStaff->value);

        $this->studentUserA = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserA->assignRole(RoleName::Student->value);

        $this->studentUserB = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'alan@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserB->assignRole(RoleName::Student->value);

        $this->studentA = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserA->id,
            'student_code' => 'ASI-26-00701',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentB = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserB->id,
            'student_code' => 'ASI-26-00702',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->otherInstitutionStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'student_code' => 'HOR-26-00010',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-12-09',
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

        $this->freeSeminarClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Free Physics Seminar',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 0.00,
            'status' => 'active',
        ]);

        $this->materialService = app(LearningMaterialService::class);
        $this->printService = app(PrintService::class);

        $this->decPrintablePaid = $this->materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Dec Mechanics Workbook',
            'kind' => MaterialKind::Note->value,
            'content' => 'Workbook equations',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decPrintablePreview = $this->materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Dec Sample Formula Preview',
            'kind' => MaterialKind::Note->value,
            'content' => 'Formula teaser',
            'visibility' => MaterialVisibility::Preview->value,
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decPrintableSecondItem = $this->materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Dec Optics Past Paper Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Optics problems',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decNonPrintableItem = $this->materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Dec Digital Slides Only',
            'kind' => MaterialKind::Link->value,
            'url' => 'https://example.org/slides',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => false,
            'month' => '2026-12-01',
        ]);

        $this->novPrintableItem = $this->materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Nov Kinematics Booklet',
            'kind' => MaterialKind::Note->value,
            'content' => 'Kinematics summary',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-11-01',
        ]);
    }

    public function test_unpaid_student_cannot_print_even_within_grace_or_on_preview_or_with_half_free_card(): void
    {
        $this->enroll($this->studentA, $this->physicsClass);

        // Even though Dec 3 is within fees.grace_days = 7, unpaid students CANNOT print (§7.7)
        $evalPaidItem = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertFalse($evalPaidItem['eligible']);
        $this->assertFalse($evalPaidItem['financially_eligible']);
        $this->assertSame('unpaid', $evalPaidItem['reason']);

        // Preview visibility does NOT grant free physical printing when fees are unpaid
        $evalPreviewItem = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePreview);
        $this->assertFalse($evalPreviewItem['eligible']);
        $this->assertSame('unpaid', $evalPreviewItem['reason']);

        // Half FreeCard without paying remaining 50% still blocks physical printing
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentA->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Half,
            'status' => FreeCardStatus::Active,
            'reason' => '50% fee concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-10-01',
        ]);
        $this->assertFalse($this->printService->canPrint($this->studentA, $this->decPrintablePaid));

        // Pending slip still blocks printing until cashier approves
        $payment = Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentA->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-12-01',
            'base_amount' => 4000.00,
            'discount_amount' => 2000.00,
            'amount' => 2000.00,
            'status' => PaymentStatus::Pending,
            'submitted_by' => $this->studentUserA->id,
            'submitted_at' => now(),
        ]);
        $pendingEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertFalse($pendingEval['eligible']);
        $this->assertSame('payment_pending', $pendingEval['reason']);

        try {
            $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);
            $this->fail('Expected InvalidArgumentException when printing for pending payment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('pending', strtolower($e->getMessage()));
        }

        // Rejected slip keeps printing locked
        $payment->update(['status' => PaymentStatus::Rejected, 'reject_reason' => 'Blurry slip']);
        $rejEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertFalse($rejEval['eligible']);
        $this->assertSame('payment_rejected', $rejEval['reason']);

        // Approving the remaining 50% payment unlocks printing
        $payment->update(['status' => PaymentStatus::Paid, 'reject_reason' => null, 'reviewed_by' => $this->admin->id]);
        $this->assertTrue($this->printService->canPrint($this->studentA, $this->decPrintablePaid));
    }

    public function test_paid_free_card_and_exempt_students_can_print_while_unenrolled_non_printable_and_inactive_cannot(): void
    {
        // Unenrolled student denied even with global Full FreeCard
        $card = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentA->id,
            'class_id' => null,
            'type' => FreeCardType::Full,
            'status' => FreeCardStatus::Active,
            'reason' => 'Merit scholar',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-10-01',
        ]);
        $this->assertSame('not_enrolled', $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid)['reason']);

        // Once enrolled, Full FreeCard student IS eligible
        $this->enroll($this->studentA, $this->physicsClass);
        $this->enroll($this->studentA, $this->freeSeminarClass);

        $freeCardEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertTrue($freeCardEval['eligible']);
        $this->assertSame('eligible_initial', $freeCardEval['reason']);
        $this->assertSame(PaymentStatus::FreeCard, $freeCardEval['payment_status']);

        // Free seminar class & 100% discount also unlock as exempt
        $card->update(['status' => FreeCardStatus::Revoked]);
        $seminarNote = $this->materialService->create($this->teacher, $this->freeSeminarClass, [
            'title' => 'Seminar Handout',
            'kind' => MaterialKind::Note->value,
            'content' => 'Notes',
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);
        $this->assertTrue($this->printService->canPrint($this->studentA, $seminarNote));

        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentA->id,
            'class_id' => $this->physicsClass->id,
            'category' => DiscountCategory::Merit,
            'type' => DiscountType::Percent,
            'value' => 100,
            'reason' => '100% waiver',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);
        $this->assertTrue($this->printService->canPrint($this->studentA, $this->decPrintablePaid));

        // Non-printable item always blocked
        $nonPrintEval = $this->printService->evaluateEligibility($this->studentA, $this->decNonPrintableItem);
        $this->assertFalse($nonPrintEval['eligible']);
        $this->assertSame('not_printable', $nonPrintEval['reason']);

        // Suspended student blocked
        $this->studentA->update(['status' => StudentStatus::Suspended]);
        $this->assertSame('inactive_student', $this->printService->evaluateEligibility($this->studentA->fresh(), $this->decPrintablePaid)['reason']);

        // Cross-institution student blocked
        $this->assertSame('institution_mismatch', $this->printService->evaluateEligibility($this->otherInstitutionStudent, $this->decPrintablePaid)['reason']);
    }

    public function test_enforces_per_material_per_student_per_month_limit_and_configurable_quota(): void
    {
        $this->enroll($this->studentA, $this->physicsClass);
        $this->enroll($this->studentB, $this->physicsClass);

        $this->markPaid($this->studentA, $this->physicsClass, '2026-12-01');
        $this->markPaid($this->studentA, $this->physicsClass, '2026-11-01');
        $this->markPaid($this->studentB, $this->physicsClass, '2026-12-01');

        // Default limit = 1 per material, per student, per month
        $firstPrint = $this->printService->markPrinted(
            $this->studentA,
            $this->decPrintablePaid,
            $this->printingStaff,
            copies: 1,
            notes: 'Counter #1'
        );

        $this->assertSame(1, $firstPrint->copies);
        $this->assertSame($this->printingStaff->id, (int) $firstPrint->printed_by);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'printing.marked',
            'subject_type' => PrintRecord::class,
            'subject_id' => $firstPrint->id,
        ]);

        // Second attempt in same month for same student & material fails cleanly
        $afterEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertFalse($afterEval['eligible']);
        $this->assertTrue($afterEval['financially_eligible']);
        $this->assertSame('limit_reached', $afterEval['reason']);
        $this->assertSame(1, $afterEval['initial_prints_used']);
        $this->assertSame(0, $afterEval['remaining_initial']);
        $this->assertSame($firstPrint->id, $afterEval['latest_print_record']?->id);

        try {
            $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);
            $this->fail('Expected InvalidArgumentException when monthly limit is exhausted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('limit', strtolower($e->getMessage()));
        }

        // Student A CAN still print a DIFFERENT material in December AND CAN print in November
        $secondItemPrint = $this->printService->markPrinted($this->studentA, $this->decPrintableSecondItem, $this->printingStaff);
        $novPrint = $this->printService->markPrinted($this->studentA, $this->novPrintableItem, $this->printingStaff);
        $this->assertNotSame($firstPrint->id, $secondItemPrint->id);
        $this->assertNotSame($firstPrint->id, $novPrint->id);

        // Student B CAN still print the SAME December material for themselves
        $studentBPrint = $this->printService->markPrinted($this->studentB, $this->decPrintablePaid, $this->printingStaff);
        $this->assertSame($this->studentB->id, (int) $studentBPrint->student_id);

        // Increasing institution limit (`printing.max_per_material_per_month` = 2) unlocks 1 additional initial print for Student A
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'printing.max_per_material_per_month',
            'value' => '2',
            'type' => 'integer',
        ]);

        $higherLimitEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertTrue($higherLimitEval['eligible']);
        $this->assertSame(2, $higherLimitEval['max_per_month']);
        $this->assertSame(1, $higherLimitEval['remaining_initial']);

        $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);
        $this->assertFalse($this->printService->canPrint($this->studentA, $this->decPrintablePaid));
    }

    public function test_approved_reprint_request_grants_exactly_one_extra_single_use_print(): void
    {
        $this->enroll($this->studentA, $this->physicsClass);
        $this->markPaid($this->studentA, $this->physicsClass, '2026-12-01');

        $initialRecord = $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);
        $this->assertFalse($this->printService->canPrint($this->studentA, $this->decPrintablePaid));

        // Staff requests a reprint
        $reprintRequest = $this->printService->requestReprint(
            $initialRecord,
            $this->printingStaff,
            'Pages damaged by printer jam'
        );
        $this->assertSame(ReprintRequestStatus::Pending, $reprintRequest->status);

        $pendingEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertFalse($pendingEval['eligible']);
        $this->assertSame($reprintRequest->id, $pendingEval['pending_reprint_request_id']);

        // Printing staff cannot approve their own reprint request
        try {
            $this->printService->approveReprint($reprintRequest, $this->printingStaff);
            $this->fail('Expected AuthorizationException when non-admin approves reprint.');
        } catch (AuthorizationException) {
            // Expected
        }

        // Rejection leaves limit closed
        $rejected = $this->printService->rejectReprint($reprintRequest, $this->admin, 'Wait for batch verification');
        $this->assertSame(ReprintRequestStatus::Rejected, $rejected->status);
        $this->assertFalse($this->printService->canPrint($this->studentA, $this->decPrintablePaid));

        // New request approved by admin unlocks exactly 1 single extra print
        $secondReq = $this->printService->requestReprint($initialRecord, $this->printingStaff, 'Verified lost tute');
        $approvedReq = $this->printService->approveReprint($secondReq, $this->admin, 'Verified with class monitor');
        $this->assertSame(ReprintRequestStatus::Approved, $approvedReq->status);
        $this->assertTrue($approvedReq->isAvailableToUse());

        $unlockedEval = $this->printService->evaluateEligibility($this->studentA, $this->decPrintablePaid);
        $this->assertTrue($unlockedEval['eligible']);
        $this->assertSame('eligible_reprint', $unlockedEval['reason']);
        $this->assertSame(1, $unlockedEval['available_prints']);
        $this->assertSame($approvedReq->id, $unlockedEval['available_reprint_request_id']);

        // Trying to claim > 1 copy on an approved single-use reprint fails
        try {
            $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff, copies: 2);
            $this->fail('Expected InvalidArgumentException when requesting 2 copies on single-use reprint.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('single extra copy', strtolower($e->getMessage()));
        }

        // Printing 1 copy consumes the reprint allowance permanently
        $reprintRecord = $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);
        $this->assertSame($approvedReq->id, (int) $reprintRecord->reprint_request_id);
        $this->assertNotNull($approvedReq->fresh()->used_at);
        $this->assertFalse($this->printService->canPrint($this->studentA, $this->decPrintablePaid));
        $this->assertSame(
            1,
            Activity::where('event', 'printing.reprint_used')->where('subject_id', $reprintRecord->id)->count()
        );
    }

    public function test_batch_evaluation_and_operator_authorization_enforced(): void
    {
        $this->enroll($this->studentA, $this->physicsClass);
        $this->markPaid($this->studentA, $this->physicsClass, '2026-12-01');
        $this->printService->markPrinted($this->studentA, $this->decPrintablePaid, $this->printingStaff);

        $materials = new Collection([
            $this->decPrintablePaid,
            $this->decPrintablePreview,
            $this->decNonPrintableItem,
            $this->novPrintableItem,
        ]);

        $batch = $this->printService->evaluateManyForStudent($this->studentA, $materials);
        $this->assertCount(4, $batch);

        foreach ($materials as $item) {
            $single = $this->printService->evaluateEligibility($this->studentA, $item);
            $this->assertSame($single['eligible'], $batch[$item->id]['eligible']);
            $this->assertSame($single['reason'], $batch[$item->id]['reason']);
            $this->assertSame($single['financially_eligible'], $batch[$item->id]['financially_eligible']);
        }

        // Student & teacher cannot execute markPrinted()
        try {
            $this->printService->markPrinted($this->studentA, $this->decPrintableSecondItem, $this->teacher);
            $this->fail('Expected AuthorizationException for teacher calling markPrinted.');
        } catch (AuthorizationException) {
            // Expected
        }

        // Cross-institution printing staff cannot execute markPrinted()
        $this->expectException(AuthorizationException::class);
        $this->printService->markPrinted($this->studentA, $this->decPrintableSecondItem, $this->otherInstitutionPrinter);
    }

    private function enroll(Student $student, SchoolClass $schoolClass): void
    {
        Enrollment::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'class_id' => $schoolClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);
    }

    private function markPaid(Student $student, SchoolClass $schoolClass, string $month): void
    {
        Payment::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'class_id' => $schoolClass->id,
            'month' => $month,
            'base_amount' => $schoolClass->fee_amount,
            'discount_amount' => 0.00,
            'amount' => $schoolClass->fee_amount,
            'status' => PaymentStatus::Paid,
            'submitted_by' => $student->user_id,
            'submitted_at' => now()->subDay(),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subHours(6),
        ]);
    }
}
