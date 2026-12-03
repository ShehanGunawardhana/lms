<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardType;
use App\Enums\PaymentStatus;
use App\Enums\ReprintRequestStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\ReprintRequest;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PrintService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
    ) {}

    /**
     * Resolve configured maximum initial prints per material, per student, per month (§7.7).
     */
    public function getMaxPrintsPerMaterialPerMonth(?int $institutionId = null): int
    {
        if ($institutionId !== null) {
            $setting = Setting::query()
                ->where('institution_id', $institutionId)
                ->where('key', 'printing.max_per_material_per_month')
                ->first();

            if ($setting !== null) {
                return max(1, (int) $setting->getTypedValue());
            }

            return max(1, (int) config('portal.printing.max_per_material_per_month', 1));
        }

        return max(1, (int) portal_setting(
            'printing.max_per_material_per_month',
            config('portal.printing.max_per_material_per_month', 1)
        ));
    }

    /**
     * Determine whether a student is currently eligible to print a copy of a material (§7.7).
     */
    public function canPrint(Student $student, LearningMaterial $material): bool
    {
        return $this->evaluateEligibility($student, $material)['eligible'];
    }

    /**
     * Evaluate full printing eligibility: institution, enrollment, paid/free-card status,
     * monthly per-material limit, and any approved unused single-use reprint (§7.7).
     *
     * @return array{
     *     eligible: bool,
     *     financially_eligible: bool,
     *     reason: string,
     *     payment_status: PaymentStatus,
     *     max_per_month: int,
     *     initial_prints_used: int,
     *     total_copies_printed: int,
     *     remaining_initial: int,
     *     approved_unused_reprints: int,
     *     available_prints: int,
     *     pending_reprint_request_id: int|null,
     *     available_reprint_request_id: int|null,
     *     latest_print_record: PrintRecord|null,
     *     month_key: string
     * }
     */
    public function evaluateEligibility(Student $student, LearningMaterial $material): array
    {
        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;
        $institutionId = (int) $material->institution_id;
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthKey = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();
        $maxPerMonth = $this->getMaxPrintsPerMaterialPerMonth($institutionId);

        if (
            $schoolClass === null
            || (int) $student->institution_id !== $institutionId
            || (int) $schoolClass->institution_id !== $institutionId
        ) {
            return $this->buildIneligibleResult('institution_mismatch', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);
        }

        if (! $material->is_printable) {
            return $this->buildIneligibleResult('not_printable', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);
        }

        if ($this->isInactiveStudent($student)) {
            return $this->buildIneligibleResult('inactive_student', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);
        }

        $isEnrolled = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('class_id', $material->class_id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();

        if (! $isEnrolled) {
            return $this->buildIneligibleResult('not_enrolled', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);
        }

        $slotPayments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('class_id', $material->class_id)
            ->whereDate('month', $monthKey)
            ->orderByDesc('id')
            ->get(['id', 'status']);

        $printRecords = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('material_id', $material->id)
            ->where('student_id', $student->id)
            ->whereDate('month', $monthKey)
            ->orderByDesc('id')
            ->get();

        $reprintRequests = $printRecords->isEmpty()
            ? new Collection
            : ReprintRequest::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('print_record_id', $printRecords->pluck('id')->all())
                ->orderBy('id')
                ->get();

        return $this->evaluateSlot(
            student: $student,
            schoolClass: $schoolClass,
            monthKey: $monthKey,
            maxPerMonth: $maxPerMonth,
            slotPayments: $slotPayments,
            cachedFeeSummary: null,
            printRecords: $printRecords,
            reprintRequests: $reprintRequests,
        );
    }

    /**
     * Evaluate printing eligibility across multiple materials for one student without N+1 queries (§7.7).
     *
     * @param  Collection<int, LearningMaterial>  $materials
     * @return array<int, array<string, mixed>>
     */
    public function evaluateManyForStudent(Student $student, Collection $materials): array
    {
        if ($materials->isEmpty()) {
            return [];
        }

        $institutionId = (int) $student->institution_id;
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $maxPerMonth = $this->getMaxPrintsPerMaterialPerMonth($institutionId);
        $inactiveStudent = $this->isInactiveStudent($student);

        $classIds = $materials
            ->filter(fn (LearningMaterial $m): bool => (int) $m->institution_id === $institutionId)
            ->pluck('class_id')
            ->unique()
            ->values();

        /** @var array<int, bool> $enrolledMap */
        $enrolledMap = [];
        if (! $inactiveStudent && $classIds->isNotEmpty()) {
            $enrolledIds = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->where('status', EnrollmentStatus::Active->value)
                ->pluck('class_id');

            foreach ($enrolledIds as $enrolledId) {
                $enrolledMap[(int) $enrolledId] = true;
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
                    foreach ($monthKeys as $mk) {
                        $q->orWhereDate('month', $mk);
                    }
                })
                ->orderByDesc('id')
                ->get(['id', 'class_id', 'month', 'status']);

            foreach ($allPayments as $payment) {
                $slotKey = $payment->class_id.':'.$payment->month->toDateString();
                if (! isset($paymentsBySlot[$slotKey])) {
                    $paymentsBySlot[$slotKey] = new Collection;
                }
                $paymentsBySlot[$slotKey]->push($payment);
            }
        }

        $materialIds = $materials->pluck('id')->all();
        /** @var array<string, Collection<int, PrintRecord>> $recordsBySlot */
        $recordsBySlot = [];
        /** @var array<int, Collection<int, ReprintRequest>> $reprintsByRecord */
        $reprintsByRecord = [];

        if ($materialIds !== []) {
            $allRecords = PrintRecord::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereIn('material_id', $materialIds)
                ->orderByDesc('id')
                ->get();

            foreach ($allRecords as $record) {
                $mKey = $record->material_id.':'.$record->month->toDateString();
                if (! isset($recordsBySlot[$mKey])) {
                    $recordsBySlot[$mKey] = new Collection;
                }
                $recordsBySlot[$mKey]->push($record);
            }

            if ($allRecords->isNotEmpty()) {
                $allReprints = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('print_record_id', $allRecords->pluck('id')->all())
                    ->orderBy('id')
                    ->get();

                foreach ($allReprints as $reprint) {
                    if (! isset($reprintsByRecord[$reprint->print_record_id])) {
                        $reprintsByRecord[$reprint->print_record_id] = new Collection;
                    }
                    $reprintsByRecord[$reprint->print_record_id]->push($reprint);
                }
            }
        }

        /** @var array<string, array<string, mixed>> $feeSummaryCache */
        $feeSummaryCache = [];
        $results = [];

        foreach ($materials as $material) {
            $schoolClass = $material->schoolClass;
            $monthKey = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();

            if (
                $schoolClass === null
                || (int) $material->institution_id !== $institutionId
                || (int) $schoolClass->institution_id !== $institutionId
            ) {
                $results[$material->id] = $this->buildIneligibleResult('institution_mismatch', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);

                continue;
            }

            if (! $material->is_printable) {
                $results[$material->id] = $this->buildIneligibleResult('not_printable', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);

                continue;
            }

            if ($inactiveStudent) {
                $results[$material->id] = $this->buildIneligibleResult('inactive_student', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);

                continue;
            }

            if (! isset($enrolledMap[(int) $material->class_id])) {
                $results[$material->id] = $this->buildIneligibleResult('not_enrolled', false, PaymentStatus::Unpaid, $maxPerMonth, $monthKey);

                continue;
            }

            $slotKey = $material->class_id.':'.$monthKey;
            if (! isset($feeSummaryCache[$slotKey])) {
                $feeSummaryCache[$slotKey] = $this->feeCalculationService->calculateClassFee(
                    $student,
                    $schoolClass,
                    $monthKey,
                );
            }

            $slotRecords = $recordsBySlot[$material->id.':'.$monthKey] ?? new Collection;
            $slotReprints = new Collection;
            foreach ($slotRecords as $rec) {
                if (isset($reprintsByRecord[$rec->id])) {
                    foreach ($reprintsByRecord[$rec->id] as $rr) {
                        $slotReprints->push($rr);
                    }
                }
            }

            $results[$material->id] = $this->evaluateSlot(
                student: $student,
                schoolClass: $schoolClass,
                monthKey: $monthKey,
                maxPerMonth: $maxPerMonth,
                slotPayments: $paymentsBySlot[$slotKey] ?? new Collection,
                cachedFeeSummary: $feeSummaryCache[$slotKey],
                printRecords: $slotRecords,
                reprintRequests: $slotReprints,
            );
        }

        return $results;
    }

    /**
     * Mark a material as printed for an eligible student, enforcing monthly limits & consuming
     * an approved single-use reprint when the monthly base allowance is exhausted (§7.7).
     *
     * @throws AuthorizationException
     */
    public function markPrinted(
        Student $student,
        LearningMaterial $material,
        User $staff,
        int $copies = 1,
        ?string $notes = null,
    ): PrintRecord {
        $this->guardPrintingOperator($staff, (int) $material->institution_id);

        if ($copies < 1) {
            throw new InvalidArgumentException(__('Printed copies count must be at least 1.'));
        }

        $material->loadMissing('schoolClass');
        $institutionId = (int) $material->institution_id;
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthKey = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();

        return DB::transaction(function () use ($student, $material, $staff, $copies, $notes, $institutionId, $monthKey): PrintRecord {
            // Lock existing slot records to enforce concurrency-safe monthly limit accounting
            PrintRecord::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('material_id', $material->id)
                ->where('student_id', $student->id)
                ->whereDate('month', $monthKey)
                ->lockForUpdate()
                ->get(['id']);

            $eval = $this->evaluateEligibility($student, $material);

            if (! $eval['financially_eligible']) {
                throw new InvalidArgumentException(match ($eval['reason']) {
                    'not_printable' => __('This material is not marked as printable.'),
                    'not_enrolled' => __('Student is not actively enrolled in this class.'),
                    'inactive_student' => __('Inactive or suspended students cannot be marked for printing.'),
                    'institution_mismatch' => __('Student and material belong to different institutions.'),
                    'payment_pending' => __('Student payment slip is still pending cashier verification.'),
                    'payment_rejected' => __('Student payment slip was rejected; settlement is required before printing.'),
                    default => __('Unpaid student without an active free card cannot print this material.'),
                });
            }

            $usedReprintRequest = null;

            if ($eval['remaining_initial'] >= $copies) {
                // Uses monthly initial print quota
            } elseif ($eval['remaining_initial'] > 0) {
                throw new InvalidArgumentException(__(
                    'Requested :requested copies exceeds remaining monthly allowance (:remaining left).',
                    ['requested' => $copies, 'remaining' => $eval['remaining_initial']]
                ));
            } elseif ($eval['available_reprint_request_id'] !== null) {
                if ($copies !== 1) {
                    throw new InvalidArgumentException(__('An approved reprint grants only a single extra copy (1).'));
                }

                $usedReprintRequest = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->lockForUpdate()
                    ->find($eval['available_reprint_request_id']);

                if ($usedReprintRequest === null || ! $usedReprintRequest->isAvailableToUse()) {
                    throw new InvalidArgumentException(__('No valid unused approved reprint allowance was found.'));
                }

                $usedReprintRequest->update([
                    'used_at' => now(),
                ]);
            } else {
                throw new InvalidArgumentException(__(
                    'Monthly print limit (:limit) already reached for this material. An admin-approved reprint request is required.',
                    ['limit' => $eval['max_per_month']]
                ));
            }

            $record = PrintRecord::create([
                'institution_id' => $institutionId,
                'material_id' => $material->id,
                'student_id' => $student->id,
                'class_id' => $material->class_id,
                'month' => $monthKey,
                'printed_by' => $staff->id,
                'printed_at' => now(),
                'copies' => $copies,
                'reprint_request_id' => $usedReprintRequest?->id,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $eventName = $usedReprintRequest !== null ? 'printing.reprint_used' : 'printing.marked';
            audit(
                $eventName,
                "Printed '{$material->title}' ({$copies} copy/copies) for {$student->student_code} ({$monthKey})",
                $record,
                [
                    'material_id' => $material->id,
                    'student_id' => $student->id,
                    'class_id' => $material->class_id,
                    'month' => $monthKey,
                    'copies' => $copies,
                    'reprint_request_id' => $usedReprintRequest?->id,
                ],
                $staff,
            );

            return $record->fresh(['material', 'student', 'schoolClass', 'printedBy', 'reprintRequest']) ?? $record;
        });
    }

    /**
     * Request a single-use reprint for an already printed record (§7.7).
     *
     * @throws AuthorizationException
     */
    public function requestReprint(PrintRecord $printRecord, User $requester, string $reason): ReprintRequest
    {
        $this->guardPrintingOperator($requester, (int) $printRecord->institution_id);

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException(__('A written reason is required to request a reprint.'));
        }

        $institutionId = (int) $printRecord->institution_id;

        return DB::transaction(function () use ($printRecord, $requester, $trimmedReason, $institutionId): ReprintRequest {
            $existingPendingOrUnused = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereHas('printRecord', function ($q) use ($printRecord): void {
                    $q->where('material_id', $printRecord->material_id)
                        ->where('student_id', $printRecord->student_id)
                        ->whereDate('month', $printRecord->month->toDateString());
                })
                ->where(function ($q): void {
                    $q->where('status', ReprintRequestStatus::Pending->value)
                        ->orWhere(function ($q2): void {
                            $q2->where('status', ReprintRequestStatus::Approved->value)
                                ->whereNull('used_at');
                        });
                })
                ->exists();

            if ($existingPendingOrUnused) {
                throw new InvalidArgumentException(__('A pending or unused approved reprint request already exists for this material and month.'));
            }

            $request = ReprintRequest::create([
                'institution_id' => $institutionId,
                'print_record_id' => $printRecord->id,
                'requested_by' => $requester->id,
                'reason' => $trimmedReason,
                'status' => ReprintRequestStatus::Pending,
            ]);

            audit(
                'printing.reprint_requested',
                "Requested reprint for PrintRecord #{$printRecord->id}: {$trimmedReason}",
                $request,
                [
                    'print_record_id' => $printRecord->id,
                    'material_id' => $printRecord->material_id,
                    'student_id' => $printRecord->student_id,
                    'month' => $printRecord->month->toDateString(),
                ],
                $requester,
            );

            return $request;
        });
    }

    /**
     * Admin approves a pending reprint request, granting a single extra print allowance (§7.7).
     *
     * @throws AuthorizationException
     */
    public function approveReprint(ReprintRequest $reprintRequest, User $admin, ?string $decisionNotes = null): ReprintRequest
    {
        $this->guardAdminApprover($admin, (int) $reprintRequest->institution_id);

        if (! $reprintRequest->isPending()) {
            throw new InvalidArgumentException(__('Only pending reprint requests can be approved.'));
        }

        $reprintRequest->update([
            'status' => ReprintRequestStatus::Approved,
            'approved_by' => $admin->id,
            'decided_at' => now(),
            'decision_notes' => $decisionNotes !== null && trim($decisionNotes) !== '' ? trim($decisionNotes) : null,
        ]);

        audit(
            'printing.reprint_approved',
            "Approved single-use reprint request #{$reprintRequest->id}",
            $reprintRequest,
            ['print_record_id' => $reprintRequest->print_record_id],
            $admin,
        );

        return $reprintRequest->fresh() ?? $reprintRequest;
    }

    /**
     * Admin rejects a pending reprint request with a mandatory reason (§7.7).
     *
     * @throws AuthorizationException
     */
    public function rejectReprint(ReprintRequest $reprintRequest, User $admin, string $decisionNotes): ReprintRequest
    {
        $this->guardAdminApprover($admin, (int) $reprintRequest->institution_id);

        if (! $reprintRequest->isPending()) {
            throw new InvalidArgumentException(__('Only pending reprint requests can be rejected.'));
        }

        $trimmed = trim($decisionNotes);
        if ($trimmed === '') {
            throw new InvalidArgumentException(__('A rejection reason is required when denying a reprint request.'));
        }

        $reprintRequest->update([
            'status' => ReprintRequestStatus::Rejected,
            'approved_by' => $admin->id,
            'decided_at' => now(),
            'decision_notes' => $trimmed,
        ]);

        audit(
            'printing.reprint_rejected',
            "Rejected reprint request #{$reprintRequest->id}: {$trimmed}",
            $reprintRequest,
            ['print_record_id' => $reprintRequest->print_record_id],
            $admin,
        );

        return $reprintRequest->fresh() ?? $reprintRequest;
    }

    /**
     * Resolve a scanned QR pass (SHA-256 token) or student code into counter verification data (§7.7).
     *
     * @return array{
     *     ok: bool,
     *     status: string,
     *     message: string,
     *     student: Student|null,
     *     classes: Collection<int, SchoolClass>,
     *     monthly_statuses: list<array{class_id: int, class_title: string, month_key: string, month_label: string, status: PaymentStatus, is_free_card: bool}>,
     *     materials: EloquentCollection<int, LearningMaterial>,
     *     evaluations: array<int, array<string, mixed>>
     * }
     */
    public function resolveStudentCounterScan(string $rawPayload, int $institutionId): array
    {
        $trimmed = trim($rawPayload);
        if ($trimmed === '') {
            return $this->emptyCounterScanResult('unknown', __('Scan a student QR pass or enter a valid student ID.'));
        }

        $hash = hash('sha256', $trimmed);

        /** @var StudentToken|null $token */
        $token = StudentToken::withoutGlobalScope(InstitutionScope::class)
            ->with(['student.photo'])
            ->where('institution_id', $institutionId)
            ->where('token_hash', $hash)
            ->first();

        $student = $token?->student;

        if ($token !== null) {
            if ($token->isRevoked()) {
                return $this->emptyCounterScanResult(
                    'revoked',
                    __('QR pass was revoked: :reason', ['reason' => $token->revocation_reason ?: __('Card invalidated')]),
                    $student
                );
            }
        } else {
            // Optional fallback lookup by Student Code when operator manually enters student ID at counter
            $qrPrefix = (string) config('portal.qr.prefix', 'LP1.');
            if (! str_starts_with($trimmed, $qrPrefix)) {
                /** @var Student|null $matchedByCode */
                $matchedByCode = Student::withoutGlobalScope(InstitutionScope::class)
                    ->with('photo')
                    ->where('institution_id', $institutionId)
                    ->whereRaw('LOWER(student_code) = ?', [mb_strtolower($trimmed)])
                    ->first();
                $student = $matchedByCode;
            }
        }

        if ($student === null) {
            return $this->emptyCounterScanResult('unknown', __('Unknown student QR pass or student ID.'));
        }

        if ($this->isInactiveStudent($student)) {
            return $this->emptyCounterScanResult(
                'blocked',
                __('Student account is :status and cannot be cleared for printing.', ['status' => $student->resolvedStatus()->label()]),
                $student
            );
        }

        return $this->loadStudentCounterData($student);
    }

    /**
     * Load enrolled classes, monthly fee clearance statuses, and printable materials for a verified student (§7.7).
     *
     * @return array{
     *     ok: bool,
     *     status: string,
     *     message: string,
     *     student: Student|null,
     *     classes: Collection<int, SchoolClass>,
     *     monthly_statuses: list<array{class_id: int, class_title: string, month_key: string, month_label: string, status: PaymentStatus, is_free_card: bool}>,
     *     materials: EloquentCollection<int, LearningMaterial>,
     *     evaluations: array<int, array<string, mixed>>
     * }
     */
    public function loadStudentCounterData(Student $student): array
    {
        $student->loadMissing('photo');
        $institutionId = (int) $student->institution_id;
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $currentMonthKey = $this->feeCalculationService->normalizeMonth(now($tz)->toDateString(), $tz)->toDateString();

        /** @var Collection<int, SchoolClass> $classes */
        $classes = $student->classes()
            ->withoutGlobalScope(InstitutionScope::class)
            ->where('school_classes.institution_id', $institutionId)
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->orderBy('title')
            ->get();

        $classIds = $classes->pluck('id')->all();

        if ($classIds === []) {
            return [
                'ok' => true,
                'status' => 'ready',
                'message' => __('Verified student pass — no active class enrollments found.'),
                'student' => $student,
                'classes' => $classes,
                'monthly_statuses' => [],
                'materials' => new EloquentCollection,
                'evaluations' => [],
            ];
        }

        /** @var EloquentCollection<int, LearningMaterial> $materials */
        $materials = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'session', 'file'])
            ->where('institution_id', $institutionId)
            ->whereIn('class_id', $classIds)
            ->where('is_printable', true)
            ->orderByDesc('month')
            ->orderBy('class_id')
            ->orderBy('sort')
            ->orderByDesc('id')
            ->get();

        $evaluations = $this->evaluateManyForStudent($student, $materials);

        // Collect every relevant (class_id, month_key) pair (material months + current billing month)
        /** @var array<string, array{class: SchoolClass, month_key: string}> $slotTargets */
        $slotTargets = [];
        foreach ($classes as $schoolClass) {
            $slotTargets[$schoolClass->id.':'.$currentMonthKey] = [
                'class' => $schoolClass,
                'month_key' => $currentMonthKey,
            ];
        }
        foreach ($materials as $material) {
            if ($material->schoolClass !== null) {
                $mk = $this->feeCalculationService->normalizeMonth($material->month, $tz)->toDateString();
                $slotTargets[$material->class_id.':'.$mk] = [
                    'class' => $material->schoolClass,
                    'month_key' => $mk,
                ];
            }
        }

        $monthKeys = array_values(array_unique(array_map(fn (array $s): string => $s['month_key'], $slotTargets)));
        /** @var array<string, Collection<int, Payment>> $paymentsBySlot */
        $paymentsBySlot = [];
        if ($monthKeys !== []) {
            $payments = Payment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->where(function ($q) use ($monthKeys): void {
                    foreach ($monthKeys as $mk) {
                        $q->orWhereDate('month', $mk);
                    }
                })
                ->orderByDesc('id')
                ->get(['id', 'class_id', 'month', 'status']);

            foreach ($payments as $p) {
                $sk = $p->class_id.':'.$p->month->toDateString();
                if (! isset($paymentsBySlot[$sk])) {
                    $paymentsBySlot[$sk] = new Collection;
                }
                $paymentsBySlot[$sk]->push($p);
            }
        }

        $monthlyStatuses = [];
        foreach ($slotTargets as $sk => $target) {
            $schoolClass = $target['class'];
            $mk = $target['month_key'];
            $fee = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $mk);
            $slotPayments = $paymentsBySlot[$sk] ?? new Collection;

            $isPaid = $slotPayments->contains(fn (Payment $p): bool => $p->status === PaymentStatus::Paid);
            $hasFullCard = ($fee['free_card_type'] ?? null) === FreeCardType::Full->value;
            $isExempt = (bool) $fee['is_exempt'];
            $latest = $slotPayments->first();

            if ($isPaid) {
                $status = PaymentStatus::Paid;
            } elseif ($hasFullCard || $isExempt) {
                $status = PaymentStatus::FreeCard;
            } elseif ($latest !== null && in_array($latest->status, [PaymentStatus::Pending, PaymentStatus::Rejected], true)) {
                $status = $latest->status;
            } else {
                $status = PaymentStatus::Unpaid;
            }

            $monthlyStatuses[] = [
                'class_id' => $schoolClass->id,
                'class_title' => $schoolClass->title,
                'month_key' => $mk,
                'month_label' => $fee['month_label'],
                'status' => $status,
                'is_free_card' => $hasFullCard || $isExempt,
            ];
        }

        usort($monthlyStatuses, function (array $a, array $b): int {
            $cmp = strcmp($b['month_key'], $a['month_key']);

            return $cmp !== 0 ? $cmp : strcmp($a['class_title'], $b['class_title']);
        });

        return [
            'ok' => true,
            'status' => 'ready',
            'message' => __('Verified student pass loaded cleanly.'),
            'student' => $student,
            'classes' => $classes,
            'monthly_statuses' => $monthlyStatuses,
            'materials' => $materials,
            'evaluations' => $evaluations,
        ];
    }

    /**
     * @return array{
     *     ok: bool,
     *     status: string,
     *     message: string,
     *     student: Student|null,
     *     classes: Collection<int, SchoolClass>,
     *     monthly_statuses: list<array{class_id: int, class_title: string, month_key: string, month_label: string, status: PaymentStatus, is_free_card: bool}>,
     *     materials: EloquentCollection<int, LearningMaterial>,
     *     evaluations: array<int, array<string, mixed>>
     * }
     */
    private function emptyCounterScanResult(string $status, string $message, ?Student $student = null): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'message' => $message,
            'student' => $student,
            'classes' => new Collection,
            'monthly_statuses' => [],
            'materials' => new EloquentCollection,
            'evaluations' => [],
        ];
    }

    /**
     * @param  Collection<int, Payment>  $slotPayments
     * @param  array<string, mixed>|null  $cachedFeeSummary
     * @param  Collection<int, PrintRecord>  $printRecords
     * @param  Collection<int, ReprintRequest>  $reprintRequests
     * @return array{
     *     eligible: bool,
     *     financially_eligible: bool,
     *     reason: string,
     *     payment_status: PaymentStatus,
     *     max_per_month: int,
     *     initial_prints_used: int,
     *     total_copies_printed: int,
     *     remaining_initial: int,
     *     approved_unused_reprints: int,
     *     available_prints: int,
     *     pending_reprint_request_id: int|null,
     *     available_reprint_request_id: int|null,
     *     latest_print_record: PrintRecord|null,
     *     month_key: string
     * }
     */
    private function evaluateSlot(
        Student $student,
        SchoolClass $schoolClass,
        string $monthKey,
        int $maxPerMonth,
        Collection $slotPayments,
        ?array $cachedFeeSummary,
        Collection $printRecords,
        Collection $reprintRequests,
    ): array {
        $feeSummary = $cachedFeeSummary ?? $this->feeCalculationService->calculateClassFee(
            $student,
            $schoolClass,
            $monthKey,
        );

        $isPaid = $slotPayments->contains(fn (Payment $p): bool => $p->status === PaymentStatus::Paid);
        $hasFullFreeCard = ($feeSummary['free_card_type'] ?? null) === FreeCardType::Full->value;
        $isExempt = (bool) ($feeSummary['is_exempt'] ?? false);

        $latestPayment = $slotPayments->first();
        if ($isPaid) {
            $paymentStatus = PaymentStatus::Paid;
        } elseif ($hasFullFreeCard || $isExempt) {
            $paymentStatus = PaymentStatus::FreeCard;
        } elseif ($latestPayment !== null && in_array($latestPayment->status, [PaymentStatus::Pending, PaymentStatus::Rejected], true)) {
            $paymentStatus = $latestPayment->status;
        } else {
            $paymentStatus = PaymentStatus::Unpaid;
        }

        $initialUsed = (int) $printRecords
            ->whereNull('reprint_request_id')
            ->sum('copies');
        $totalCopies = (int) $printRecords->sum('copies');
        $remainingInitial = max(0, $maxPerMonth - $initialUsed);

        $unusedApproved = $reprintRequests->filter(
            fn (ReprintRequest $rr): bool => $rr->isAvailableToUse()
        );
        /** @var ReprintRequest|null $firstAvailableReprint */
        $firstAvailableReprint = $unusedApproved->first();
        /** @var ReprintRequest|null $firstPendingReprint */
        $firstPendingReprint = $reprintRequests->first(fn (ReprintRequest $rr): bool => $rr->isPending());
        /** @var PrintRecord|null $latestRecord */
        $latestRecord = $printRecords->first();

        $approvedUnusedCount = $unusedApproved->count();
        $financiallyEligible = $isPaid || $hasFullFreeCard || $isExempt;

        if (! $financiallyEligible) {
            $lockedReason = match ($paymentStatus) {
                PaymentStatus::Pending => 'payment_pending',
                PaymentStatus::Rejected => 'payment_rejected',
                default => 'unpaid',
            };

            return [
                'eligible' => false,
                'financially_eligible' => false,
                'reason' => $lockedReason,
                'payment_status' => $paymentStatus,
                'max_per_month' => $maxPerMonth,
                'initial_prints_used' => $initialUsed,
                'total_copies_printed' => $totalCopies,
                'remaining_initial' => $remainingInitial,
                'approved_unused_reprints' => $approvedUnusedCount,
                'available_prints' => 0,
                'pending_reprint_request_id' => $firstPendingReprint?->id,
                'available_reprint_request_id' => $firstAvailableReprint?->id,
                'latest_print_record' => $latestRecord,
                'month_key' => $monthKey,
            ];
        }

        $availablePrints = $remainingInitial + ($firstAvailableReprint !== null ? 1 : 0);
        if ($remainingInitial > 0) {
            $eligible = true;
            $reason = 'eligible_initial';
        } elseif ($firstAvailableReprint !== null) {
            $eligible = true;
            $reason = 'eligible_reprint';
        } else {
            $eligible = false;
            $reason = 'limit_reached';
        }

        return [
            'eligible' => $eligible,
            'financially_eligible' => true,
            'reason' => $reason,
            'payment_status' => $paymentStatus,
            'max_per_month' => $maxPerMonth,
            'initial_prints_used' => $initialUsed,
            'total_copies_printed' => $totalCopies,
            'remaining_initial' => $remainingInitial,
            'approved_unused_reprints' => $approvedUnusedCount,
            'available_prints' => $availablePrints,
            'pending_reprint_request_id' => $firstPendingReprint?->id,
            'available_reprint_request_id' => $firstAvailableReprint?->id,
            'latest_print_record' => $latestRecord,
            'month_key' => $monthKey,
        ];
    }

    /**
     * @return array{
     *     eligible: bool,
     *     financially_eligible: bool,
     *     reason: string,
     *     payment_status: PaymentStatus,
     *     max_per_month: int,
     *     initial_prints_used: int,
     *     total_copies_printed: int,
     *     remaining_initial: int,
     *     approved_unused_reprints: int,
     *     available_prints: int,
     *     pending_reprint_request_id: int|null,
     *     available_reprint_request_id: int|null,
     *     latest_print_record: PrintRecord|null,
     *     month_key: string
     * }
     */
    private function buildIneligibleResult(
        string $reason,
        bool $financiallyEligible,
        PaymentStatus $paymentStatus,
        int $maxPerMonth,
        string $monthKey,
    ): array {
        return [
            'eligible' => false,
            'financially_eligible' => $financiallyEligible,
            'reason' => $reason,
            'payment_status' => $paymentStatus,
            'max_per_month' => $maxPerMonth,
            'initial_prints_used' => 0,
            'total_copies_printed' => 0,
            'remaining_initial' => $maxPerMonth,
            'approved_unused_reprints' => 0,
            'available_prints' => 0,
            'pending_reprint_request_id' => null,
            'available_reprint_request_id' => null,
            'latest_print_record' => null,
            'month_key' => $monthKey,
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

    /**
     * @throws AuthorizationException
     */
    private function guardPrintingOperator(User $actor, int $institutionId): void
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== $institutionId) {
            throw new AuthorizationException(__('Cannot print materials outside your institution.'));
        }

        if (! $actor->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::PrintingStaff->value,
        ])) {
            throw new AuthorizationException(__('Only authorized printing staff or administrators may record prints.'));
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function guardAdminApprover(User $actor, int $institutionId): void
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== $institutionId) {
            throw new AuthorizationException(__('Cannot decide reprint requests outside your institution.'));
        }

        if (! $actor->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ])) {
            throw new AuthorizationException(__('Only administrators may approve or reject reprint requests.'));
        }
    }
}
