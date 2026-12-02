<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardType;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MaterialAccessService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
    ) {}

    /**
     * Determine whether an enrolled student may open a lecture material item (§7.6).
     */
    public function canAccess(
        Student $student,
        LearningMaterial $material,
        ?CarbonInterface $asOf = null,
    ): bool {
        return $this->evaluateAccess($student, $material, $asOf)['allowed'];
    }

    /**
     * Determine whether an enrolled student may download an unlocked lecture material item.
     */
    public function canDownload(
        Student $student,
        LearningMaterial $material,
        ?CarbonInterface $asOf = null,
    ): bool {
        return $this->evaluateAccess($student, $material, $asOf)['can_download'];
    }

    /**
     * Evaluate full material access eligibility and locking diagnostics for a student (§7.6).
     *
     * @return array{
     *     allowed: bool,
     *     reason: string,
     *     is_enrolled: bool,
     *     is_paid: bool,
     *     has_free_card: bool,
     *     has_half_free_card: bool,
     *     is_exempt: bool,
     *     is_preview: bool,
     *     is_within_grace: bool,
     *     grace_ends_on: Carbon|null,
     *     payment_status: PaymentStatus,
     *     latest_payment_id: int|null,
     *     reject_reason: string|null,
     *     can_download: bool,
     *     can_print: bool,
     *     needs_slip_upload: bool,
     *     fee_summary: array<string, mixed>|null
     * }
     */
    public function evaluateAccess(
        Student $student,
        LearningMaterial $material,
        ?CarbonInterface $asOf = null,
    ): array {
        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;

        if (
            $schoolClass === null
            || (int) $student->institution_id !== (int) $material->institution_id
            || (int) $schoolClass->institution_id !== (int) $material->institution_id
        ) {
            return $this->buildDeniedEvaluation($material, 'institution_mismatch', false);
        }

        if ($this->isInactiveStudent($student)) {
            return $this->buildDeniedEvaluation($material, 'inactive_student', false);
        }

        $isEnrolled = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', (int) $material->institution_id)
            ->where('student_id', $student->id)
            ->where('class_id', $material->class_id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();

        if (! $isEnrolled) {
            return $this->buildDeniedEvaluation($material, 'not_enrolled', false);
        }

        $tz = $this->feeCalculationService->resolveInstitutionTimezone((int) $material->institution_id);
        $monthKey = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();

        $payments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', (int) $material->institution_id)
            ->where('student_id', $student->id)
            ->where('class_id', $material->class_id)
            ->whereDate('month', $monthKey)
            ->orderByDesc('id')
            ->get(['id', 'status', 'reject_reason']);

        return $this->evaluateEnrolledMaterial(
            student: $student,
            schoolClass: $schoolClass,
            material: $material,
            monthKey: $monthKey,
            slotPayments: $payments,
            cachedFeeSummary: null,
            asOf: $asOf,
        );
    }

    /**
     * Evaluate material access across many items for a student without N+1 queries (§7.6).
     *
     * @param  Collection<int, LearningMaterial>  $materials
     * @return array<int, array{
     *     allowed: bool,
     *     reason: string,
     *     is_enrolled: bool,
     *     is_paid: bool,
     *     has_free_card: bool,
     *     has_half_free_card: bool,
     *     is_exempt: bool,
     *     is_preview: bool,
     *     is_within_grace: bool,
     *     grace_ends_on: Carbon|null,
     *     payment_status: PaymentStatus,
     *     latest_payment_id: int|null,
     *     reject_reason: string|null,
     *     can_download: bool,
     *     can_print: bool,
     *     needs_slip_upload: bool,
     *     fee_summary: array<string, mixed>|null
     * }>
     */
    public function evaluateMany(
        Student $student,
        Collection $materials,
        ?CarbonInterface $asOf = null,
    ): array {
        if ($materials->isEmpty()) {
            return [];
        }

        (new EloquentCollection($materials->all()))->loadMissing('schoolClass');
        $institutionId = (int) $student->institution_id;
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $inactiveStudent = $this->isInactiveStudent($student);

        $classIds = $materials
            ->filter(fn (LearningMaterial $m): bool => (int) $m->institution_id === $institutionId)
            ->pluck('class_id')
            ->unique()
            ->values();

        /** @var array<int, bool> $enrolledMap */
        $enrolledMap = [];
        if (! $inactiveStudent && $classIds->isNotEmpty()) {
            $enrolledClassIds = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->where('status', EnrollmentStatus::Active->value)
                ->pluck('class_id');

            foreach ($enrolledClassIds as $enrolledClassId) {
                $enrolledMap[(int) $enrolledClassId] = true;
            }
        }

        $monthKeys = $materials
            ->filter(fn (LearningMaterial $m): bool => (int) $m->institution_id === $institutionId)
            ->map(fn (LearningMaterial $m): string => $this->feeCalculationService->normalizeMonth($m->month, $tz)->toDateString())
            ->unique()
            ->values();

        /** @var array<string, Collection<int, Payment>> $paymentsBySlot */
        $paymentsBySlot = [];
        if (! $inactiveStudent && $classIds->isNotEmpty() && $monthKeys->isNotEmpty()) {
            $allPayments = Payment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->where(function ($q) use ($monthKeys): void {
                    foreach ($monthKeys as $monthKey) {
                        $q->orWhereDate('month', $monthKey);
                    }
                })
                ->orderByDesc('id')
                ->get(['id', 'class_id', 'month', 'status', 'reject_reason']);

            foreach ($allPayments as $payment) {
                $slotKey = $payment->class_id.':'.$payment->month->toDateString();
                if (! isset($paymentsBySlot[$slotKey])) {
                    $paymentsBySlot[$slotKey] = new Collection;
                }
                $paymentsBySlot[$slotKey]->push($payment);
            }
        }

        /** @var array<string, array<string, mixed>> $feeSummaryCache */
        $feeSummaryCache = [];
        $results = [];

        foreach ($materials as $material) {
            $schoolClass = $material->schoolClass;
            if (
                $schoolClass === null
                || (int) $material->institution_id !== $institutionId
                || (int) $schoolClass->institution_id !== $institutionId
            ) {
                $results[$material->id] = $this->buildDeniedEvaluation($material, 'institution_mismatch', false);

                continue;
            }

            if ($inactiveStudent) {
                $results[$material->id] = $this->buildDeniedEvaluation($material, 'inactive_student', false);

                continue;
            }

            if (! isset($enrolledMap[(int) $material->class_id])) {
                $results[$material->id] = $this->buildDeniedEvaluation($material, 'not_enrolled', false);

                continue;
            }

            $monthKey = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();
            $slotKey = $material->class_id.':'.$monthKey;

            if (! isset($feeSummaryCache[$slotKey])) {
                $feeSummaryCache[$slotKey] = $this->feeCalculationService->calculateClassFee(
                    $student,
                    $schoolClass,
                    $monthKey,
                    $asOf,
                );
            }

            $results[$material->id] = $this->evaluateEnrolledMaterial(
                student: $student,
                schoolClass: $schoolClass,
                material: $material,
                monthKey: $monthKey,
                slotPayments: $paymentsBySlot[$slotKey] ?? new Collection,
                cachedFeeSummary: $feeSummaryCache[$slotKey],
                asOf: $asOf,
            );
        }

        return $results;
    }

    /**
     * Evaluate whether any authenticated LMS user (staff, assigned teacher, student, guardian, printing staff)
     * is permitted to access or download a lecture material item.
     *
     * @return array{
     *     allowed: bool,
     *     can_download: bool,
     *     reason: string,
     *     evaluation: array<string, mixed>|null
     * }
     */
    public function evaluateForUser(
        User $user,
        LearningMaterial $material,
        ?CarbonInterface $asOf = null,
    ): array {
        if ($user->institution_id !== null && (int) $user->institution_id !== (int) $material->institution_id) {
            return [
                'allowed' => false,
                'can_download' => false,
                'reason' => 'institution_mismatch',
                'evaluation' => null,
            ];
        }

        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return [
                'allowed' => true,
                'can_download' => true,
                'reason' => 'staff_admin',
                'evaluation' => null,
            ];
        }

        if ($user->hasRole(RoleName::Teacher->value)) {
            $ownsClass = $schoolClass !== null && (int) $schoolClass->teacher_id === (int) $user->id;

            return [
                'allowed' => $ownsClass,
                'can_download' => $ownsClass,
                'reason' => $ownsClass ? 'class_teacher' : 'forbidden_teacher',
                'evaluation' => null,
            ];
        }

        if ($user->hasRole(RoleName::PrintingStaff->value)) {
            $printable = (bool) $material->is_printable;

            return [
                'allowed' => $printable,
                'can_download' => false,
                'reason' => $printable ? 'printing_staff' : 'not_printable',
                'evaluation' => null,
            ];
        }

        if ($user->hasRole(RoleName::Student->value)) {
            $student = $user->student()->first();
            if ($student === null) {
                return [
                    'allowed' => false,
                    'can_download' => false,
                    'reason' => 'no_student_profile',
                    'evaluation' => null,
                ];
            }

            $eval = $this->evaluateAccess($student, $material, $asOf);

            return [
                'allowed' => $eval['allowed'],
                'can_download' => $eval['can_download'],
                'reason' => $eval['reason'],
                'evaluation' => $eval,
            ];
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            $guardian = $user->guardian()->with('students')->first();
            if ($guardian === null || $guardian->students->isEmpty()) {
                return [
                    'allowed' => false,
                    'can_download' => false,
                    'reason' => 'no_linked_students',
                    'evaluation' => null,
                ];
            }

            $bestLocked = null;
            foreach ($guardian->students as $child) {
                $eval = $this->evaluateAccess($child, $material, $asOf);
                if ($eval['allowed']) {
                    return [
                        'allowed' => true,
                        'can_download' => $eval['can_download'],
                        'reason' => $eval['reason'],
                        'evaluation' => $eval,
                    ];
                }

                if ($eval['is_enrolled'] && $bestLocked === null) {
                    $bestLocked = $eval;
                }
            }

            return [
                'allowed' => false,
                'can_download' => false,
                'reason' => $bestLocked !== null ? $bestLocked['reason'] : 'not_enrolled',
                'evaluation' => $bestLocked,
            ];
        }

        return [
            'allowed' => false,
            'can_download' => false,
            'reason' => 'unauthorized_role',
            'evaluation' => null,
        ];
    }

    public function canUserAccess(
        User $user,
        LearningMaterial $material,
        ?CarbonInterface $asOf = null,
    ): bool {
        return $this->evaluateForUser($user, $material, $asOf)['allowed'];
    }

    /**
     * Evaluate enrollment-verified access across Paid, Free Card / Exempt, Preview, and Grace rules.
     *
     * @param  Collection<int, Payment>  $slotPayments
     * @param  array<string, mixed>|null  $cachedFeeSummary
     * @return array{
     *     allowed: bool,
     *     reason: string,
     *     is_enrolled: bool,
     *     is_paid: bool,
     *     has_free_card: bool,
     *     has_half_free_card: bool,
     *     is_exempt: bool,
     *     is_preview: bool,
     *     is_within_grace: bool,
     *     grace_ends_on: Carbon|null,
     *     payment_status: PaymentStatus,
     *     latest_payment_id: int|null,
     *     reject_reason: string|null,
     *     can_download: bool,
     *     can_print: bool,
     *     needs_slip_upload: bool,
     *     fee_summary: array<string, mixed>|null
     * }
     */
    private function evaluateEnrolledMaterial(
        Student $student,
        SchoolClass $schoolClass,
        LearningMaterial $material,
        string $monthKey,
        Collection $slotPayments,
        ?array $cachedFeeSummary,
        ?CarbonInterface $asOf,
    ): array {
        $feeSummary = $cachedFeeSummary ?? $this->feeCalculationService->calculateClassFee(
            $student,
            $schoolClass,
            $monthKey,
            $asOf,
        );

        $paidPayment = $slotPayments->first(fn (Payment $p): bool => $p->status === PaymentStatus::Paid);
        $latestPayment = $slotPayments->first();

        $isPaid = $paidPayment !== null;
        $hasFullFreeCard = ($feeSummary['free_card_type'] ?? null) === FreeCardType::Full->value;
        $hasHalfFreeCard = ($feeSummary['free_card_type'] ?? null) === FreeCardType::Half->value;
        $isExempt = (bool) ($feeSummary['is_exempt'] ?? false);
        $isPreview = $material->visibility === MaterialVisibility::Preview;
        $isWithinGrace = (bool) ($feeSummary['is_within_grace'] ?? false);

        /** @var Carbon|null $graceEndsOn */
        $graceEndsOn = $feeSummary['grace_ends_on'] instanceof Carbon ? $feeSummary['grace_ends_on'] : null;

        if ($isPaid) {
            $paymentStatus = PaymentStatus::Paid;
        } elseif ($hasFullFreeCard || $isExempt) {
            $paymentStatus = PaymentStatus::FreeCard;
        } elseif ($latestPayment !== null && in_array($latestPayment->status, [PaymentStatus::Pending, PaymentStatus::Rejected], true)) {
            $paymentStatus = $latestPayment->status;
        } else {
            $paymentStatus = PaymentStatus::Unpaid;
        }

        $allowed = $isPaid || $hasFullFreeCard || $isExempt || $isPreview || $isWithinGrace;

        if ($allowed) {
            if ($isPaid) {
                $reason = 'paid';
            } elseif ($hasFullFreeCard) {
                $reason = 'free_card';
            } elseif ($isExempt) {
                $reason = 'exempt';
            } elseif ($isPreview) {
                $reason = 'preview';
            } else {
                $reason = 'within_grace';
            }
        } else {
            $reason = match ($paymentStatus) {
                PaymentStatus::Pending => 'payment_pending',
                PaymentStatus::Rejected => 'payment_rejected',
                default => 'unpaid',
            };
        }

        $needsSlipUpload = ! $allowed && $paymentStatus !== PaymentStatus::Pending;

        return [
            'allowed' => $allowed,
            'reason' => $reason,
            'is_enrolled' => true,
            'is_paid' => $isPaid,
            'has_free_card' => $hasFullFreeCard,
            'has_half_free_card' => $hasHalfFreeCard,
            'is_exempt' => $isExempt,
            'is_preview' => $isPreview,
            'is_within_grace' => $isWithinGrace,
            'grace_ends_on' => $graceEndsOn,
            'payment_status' => $paymentStatus,
            'latest_payment_id' => $latestPayment?->id,
            'reject_reason' => $latestPayment?->status === PaymentStatus::Rejected ? $latestPayment->reject_reason : null,
            'can_download' => $allowed && (bool) $material->is_downloadable,
            'can_print' => $allowed && (bool) $material->is_printable,
            'needs_slip_upload' => $needsSlipUpload,
            'fee_summary' => $feeSummary,
        ];
    }

    /**
     * @return array{
     *     allowed: bool,
     *     reason: string,
     *     is_enrolled: bool,
     *     is_paid: bool,
     *     has_free_card: bool,
     *     has_half_free_card: bool,
     *     is_exempt: bool,
     *     is_preview: bool,
     *     is_within_grace: bool,
     *     grace_ends_on: Carbon|null,
     *     payment_status: PaymentStatus,
     *     latest_payment_id: int|null,
     *     reject_reason: string|null,
     *     can_download: bool,
     *     can_print: bool,
     *     needs_slip_upload: bool,
     *     fee_summary: array<string, mixed>|null
     * }
     */
    private function buildDeniedEvaluation(
        LearningMaterial $material,
        string $reason,
        bool $isEnrolled,
    ): array {
        return [
            'allowed' => false,
            'reason' => $reason,
            'is_enrolled' => $isEnrolled,
            'is_paid' => false,
            'has_free_card' => false,
            'has_half_free_card' => false,
            'is_exempt' => false,
            'is_preview' => $material->visibility === MaterialVisibility::Preview,
            'is_within_grace' => false,
            'grace_ends_on' => null,
            'payment_status' => PaymentStatus::Unpaid,
            'latest_payment_id' => null,
            'reject_reason' => null,
            'can_download' => false,
            'can_print' => false,
            'needs_slip_upload' => false,
            'fee_summary' => null,
        ];
    }

    private function isInactiveStudent(Student $student): bool
    {
        return in_array($student->status, [
            StudentStatus::Suspended,
            StudentStatus::Left,
            StudentStatus::Rejected,
        ], true);
    }
}
