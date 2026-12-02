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
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\Discount;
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
use App\Services\MaterialAccessService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class MaterialAccessServiceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $teacherA;

    private User $teacherB;

    private User $printingStaff;

    private User $studentUser;

    private User $parentUser;

    private Student $student;

    private Student $otherStudent;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private SchoolClass $freeWorkshopClass;

    private LearningMaterial $decPaidMaterial;

    private LearningMaterial $decPreviewMaterial;

    private LearningMaterial $decLockedNoDownload;

    private LearningMaterial $novPaidMaterial;

    private LearningMaterial $chemDecMaterial;

    private LearningMaterialService $materialService;

    private MaterialAccessService $accessService;

    protected function setUp(): void
    {
        parent::setUp();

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
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacherA = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher.a@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherA->assignRole(RoleName::Teacher->value);

        $this->teacherB = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher.b@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherB->assignRole(RoleName::Teacher->value);

        $this->printingStaff = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'printer@apex.edu',
            'status' => 'active',
        ]);
        $this->printingStaff->assignRole(RoleName::PrintingStaff->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'student@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'parent@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00010',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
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

        $this->otherStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'student_code' => 'HOR-26-00001',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-05-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherB->id,
            'title' => 'AL Chemistry 2026',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 3500.00,
            'status' => 'active',
        ]);

        $this->freeWorkshopClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'Free Revision Seminar',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 0.00,
            'status' => 'active',
        ]);

        $this->materialService = app(LearningMaterialService::class);
        $this->accessService = app(MaterialAccessService::class);

        $this->decPaidMaterial = $this->materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Dec Physics Full Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Paid physics content',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decPreviewMaterial = $this->materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Dec Physics Sample Preview',
            'kind' => MaterialKind::Link->value,
            'url' => 'https://example.org/preview',
            'visibility' => MaterialVisibility::Preview->value,
            'is_printable' => false,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ]);

        $this->decLockedNoDownload = $this->materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Dec Stream-Only Note',
            'kind' => MaterialKind::Note->value,
            'content' => 'Stream only lecture summary',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => false,
            'is_downloadable' => false,
            'month' => '2026-12-01',
        ]);

        $this->novPaidMaterial = $this->materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Nov Physics Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'November physics content',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-11-01',
        ]);

        $this->chemDecMaterial = $this->materialService->create($this->teacherB, $this->chemistryClass, [
            'title' => 'Dec Chemistry Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Chemistry content',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ]);
    }

    public function test_unenrolled_student_is_always_denied_even_for_preview_grace_or_global_free_card(): void
    {
        // Grant global Full FreeCard & test inside grace window (Dec 3) on Preview material — STILL denied!
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => null,
            'type' => FreeCardType::Full,
            'status' => FreeCardStatus::Active,
            'reason' => 'Merit scholarship',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-01-01',
        ]);

        $insideGrace = Carbon::parse('2026-12-03 10:00:00', 'UTC');

        $evalPreview = $this->accessService->evaluateAccess($this->student, $this->decPreviewMaterial, $insideGrace);
        $this->assertFalse($evalPreview['allowed']);
        $this->assertFalse($evalPreview['is_enrolled']);
        $this->assertSame('not_enrolled', $evalPreview['reason']);
        $this->assertFalse($evalPreview['needs_slip_upload']);

        // Dropped enrollment also denies access
        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Dropped->value,
            'source' => 'manual',
            'enrolled_at' => '2026-11-01',
        ]);

        $this->assertFalse($this->accessService->canAccess($this->student, $this->decPaidMaterial, $insideGrace));
        $this->assertFalse($this->accessService->canAccess($this->student, $this->decPreviewMaterial, $insideGrace));
    }

    public function test_inactive_student_and_cross_institution_student_are_denied(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);

        $this->assertFalse($this->accessService->canAccess($this->otherStudent, $this->decPreviewMaterial));
        $crossEval = $this->accessService->evaluateAccess($this->otherStudent, $this->decPreviewMaterial);
        $this->assertSame('institution_mismatch', $crossEval['reason']);

        $this->student->update(['status' => StudentStatus::Suspended]);
        $suspendedEval = $this->accessService->evaluateAccess($this->student->fresh(), $this->decPreviewMaterial);
        $this->assertFalse($suspendedEval['allowed']);
        $this->assertSame('inactive_student', $suspendedEval['reason']);
    }

    public function test_enrolled_student_with_approved_payment_unlocks_matching_class_and_month_only(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);
        $this->enrollActive($this->student, $this->chemistryClass);

        $this->createPayment($this->student, $this->physicsClass, '2026-12-01', PaymentStatus::Paid);

        // After grace (Dec 10) -> December Physics is UNLOCKED; Nov Physics & Dec Chemistry stay LOCKED.
        $decEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertTrue($decEval['allowed']);
        $this->assertSame('paid', $decEval['reason']);
        $this->assertTrue($decEval['is_paid']);
        $this->assertTrue($decEval['can_download']);
        $this->assertTrue($decEval['can_print']);
        $this->assertFalse($decEval['needs_slip_upload']);

        // Stream-only material respects is_downloadable = false & is_printable = false even when paid
        $noDlEval = $this->accessService->evaluateAccess($this->student, $this->decLockedNoDownload);
        $this->assertTrue($noDlEval['allowed']);
        $this->assertFalse($noDlEval['can_download']);
        $this->assertFalse($noDlEval['can_print']);

        // November Physics & December Chemistry stay unpaid/locked
        $this->assertFalse($this->accessService->canAccess($this->student, $this->novPaidMaterial));
        $this->assertFalse($this->accessService->canAccess($this->student, $this->chemDecMaterial));
    }

    public function test_pending_rejected_and_unpaid_states_after_grace_provide_diagnostics(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);

        // Unpaid after grace
        $unpaid = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertFalse($unpaid['allowed']);
        $this->assertSame('unpaid', $unpaid['reason']);
        $this->assertSame(PaymentStatus::Unpaid, $unpaid['payment_status']);
        $this->assertTrue($unpaid['needs_slip_upload']);

        // Rejected slip after grace
        $rejected = $this->createPayment(
            $this->student,
            $this->physicsClass,
            '2026-12-01',
            PaymentStatus::Rejected,
            'Illegible bank stamp'
        );
        $rejEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertFalse($rejEval['allowed']);
        $this->assertSame('payment_rejected', $rejEval['reason']);
        $this->assertSame(PaymentStatus::Rejected, $rejEval['payment_status']);
        $this->assertSame('Illegible bank stamp', $rejEval['reject_reason']);
        $this->assertSame($rejected->id, $rejEval['latest_payment_id']);
        $this->assertTrue($rejEval['needs_slip_upload']);

        // Newly re-uploaded Pending slip does NOT unlock paid-only materials until verified,
        // and marks needs_slip_upload = false so student sees "pending verification".
        $this->createPayment($this->student, $this->physicsClass, '2026-12-01', PaymentStatus::Pending);
        $pendEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertFalse($pendEval['allowed']);
        $this->assertSame('payment_pending', $pendEval['reason']);
        $this->assertSame(PaymentStatus::Pending, $pendEval['payment_status']);
        $this->assertFalse($pendEval['needs_slip_upload']);
    }

    public function test_full_free_card_exempt_class_and_full_discount_unlock_while_half_free_card_requires_payment(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);
        $this->enrollActive($this->student, $this->chemistryClass);
        $this->enrollActive($this->student, $this->freeWorkshopClass);

        // Free class (0 fee) unlocks with reason 'exempt'
        $freeMaterial = $this->materialService->create($this->teacherA, $this->freeWorkshopClass, [
            'title' => 'Seminar Handout',
            'kind' => MaterialKind::Note->value,
            'content' => 'Open seminar notes',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'month' => '2026-12-01',
        ]);
        $freeEval = $this->accessService->evaluateAccess($this->student, $freeMaterial);
        $this->assertTrue($freeEval['allowed']);
        $this->assertSame('exempt', $freeEval['reason']);
        $this->assertTrue($freeEval['is_exempt']);

        // Half FreeCard on Physics does NOT unlock paid-only Physics after grace without payment
        $halfCard = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Half,
            'status' => FreeCardStatus::Active,
            'reason' => '50% hardship concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
        ]);
        $halfEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertFalse($halfEval['allowed']);
        $this->assertFalse($halfEval['has_free_card']);
        $this->assertTrue($halfEval['has_half_free_card']);
        $this->assertSame('unpaid', $halfEval['reason']);

        // Upgrading to Full FreeCard unlocks Physics immediately with reason 'free_card'
        $halfCard->update(['type' => FreeCardType::Full]);
        $fullEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial);
        $this->assertTrue($fullEval['allowed']);
        $this->assertSame('free_card', $fullEval['reason']);
        $this->assertTrue($fullEval['has_free_card']);
        $this->assertSame(PaymentStatus::FreeCard, $fullEval['payment_status']);

        // Revoked FreeCard locks again after grace
        $halfCard->update(['status' => FreeCardStatus::Revoked]);
        $this->assertFalse($this->accessService->canAccess($this->student, $this->decPaidMaterial));

        // 100% Discount on Chemistry unlocks Chemistry as exempt
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->chemistryClass->id,
            'category' => DiscountCategory::Merit,
            'type' => DiscountType::Percent,
            'value' => 100,
            'reason' => 'Island rank waiver',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);
        $discountEval = $this->accessService->evaluateAccess($this->student, $this->chemDecMaterial);
        $this->assertTrue($discountEval['allowed']);
        $this->assertSame('exempt', $discountEval['reason']);
    }

    public function test_preview_and_grace_window_boundaries_are_enforced_accurately(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);

        // After grace (Dec 10), preview item is ALLOWED while paid-only item is DENIED
        $previewEval = $this->accessService->evaluateAccess($this->student, $this->decPreviewMaterial);
        $this->assertTrue($previewEval['allowed']);
        $this->assertSame('preview', $previewEval['reason']);
        $this->assertTrue($previewEval['is_preview']);
        $this->assertFalse($previewEval['is_within_grace']);

        $this->assertFalse($this->accessService->canAccess($this->student, $this->decPaidMaterial));

        // Inside grace boundary: Dec 7 23:59:59 UTC (fees.grace_days = 7) -> ALLOWED
        $lastSecondOfGrace = Carbon::parse('2026-12-07 23:59:59', 'UTC');
        $graceEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial, $lastSecondOfGrace);
        $this->assertTrue($graceEval['allowed']);
        $this->assertSame('within_grace', $graceEval['reason']);
        $this->assertTrue($graceEval['is_within_grace']);

        // At Dec 7 23:59:59, November material's grace period (ended Nov 7) is ALREADY expired -> DENIED
        $this->assertFalse($this->accessService->canAccess($this->student, $this->novPaidMaterial, $lastSecondOfGrace));

        // 1 second after December grace ends -> DENIED
        $afterGrace = Carbon::parse('2026-12-08 00:00:00', 'UTC');
        $expiredEval = $this->accessService->evaluateAccess($this->student, $this->decPaidMaterial, $afterGrace);
        $this->assertFalse($expiredEval['allowed']);
        $this->assertFalse($expiredEval['is_within_grace']);
        $this->assertSame('unpaid', $expiredEval['reason']);
    }

    public function test_batch_evaluation_and_user_role_resolution_work_consistently(): void
    {
        $this->enrollActive($this->student, $this->physicsClass);
        $this->createPayment($this->student, $this->physicsClass, '2026-12-01', PaymentStatus::Paid);

        $collection = new Collection([
            $this->decPaidMaterial,
            $this->decPreviewMaterial,
            $this->decLockedNoDownload,
            $this->novPaidMaterial,
            $this->chemDecMaterial,
        ]);

        $batch = $this->accessService->evaluateMany($this->student, $collection);
        $this->assertCount(5, $batch);

        foreach ($collection as $item) {
            $single = $this->accessService->evaluateAccess($this->student, $item);
            $this->assertSame($single['allowed'], $batch[$item->id]['allowed']);
            $this->assertSame($single['reason'], $batch[$item->id]['reason']);
            $this->assertSame($single['can_download'], $batch[$item->id]['can_download']);
        }

        // Staff / role resolution via evaluateForUser
        $this->assertTrue($this->accessService->canUserAccess($this->admin, $this->chemDecMaterial));
        $this->assertTrue($this->accessService->canUserAccess($this->teacherA, $this->decPaidMaterial));
        $this->assertFalse($this->accessService->canUserAccess($this->teacherA, $this->chemDecMaterial));
        $this->assertTrue($this->accessService->canUserAccess($this->printingStaff, $this->decPaidMaterial));
        $this->assertFalse($this->accessService->canUserAccess($this->printingStaff, $this->decLockedNoDownload));

        // Student user & linked Parent user follow student's access rules
        $this->assertTrue($this->accessService->canUserAccess($this->studentUser, $this->decPaidMaterial));
        $this->assertTrue($this->accessService->canUserAccess($this->parentUser, $this->decPaidMaterial));
        $this->assertFalse($this->accessService->canUserAccess($this->studentUser, $this->novPaidMaterial));
        $this->assertFalse($this->accessService->canUserAccess($this->parentUser, $this->novPaidMaterial));
    }

    private function enrollActive(Student $student, SchoolClass $schoolClass): void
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

    private function createPayment(
        Student $student,
        SchoolClass $schoolClass,
        string $month,
        PaymentStatus $status,
        ?string $rejectReason = null,
    ): Payment {
        return Payment::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'class_id' => $schoolClass->id,
            'month' => $month,
            'base_amount' => $schoolClass->fee_amount,
            'discount_amount' => 0.00,
            'amount' => $schoolClass->fee_amount,
            'status' => $status,
            'submitted_by' => $student->user_id,
            'submitted_at' => now(),
            'reviewed_by' => $status !== PaymentStatus::Pending ? $this->admin->id : null,
            'reviewed_at' => $status !== PaymentStatus::Pending ? now() : null,
            'reject_reason' => $rejectReason,
        ]);
    }
}
