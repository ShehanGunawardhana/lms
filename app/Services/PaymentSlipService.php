<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\DuplicatePaymentSlipException;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentSlipService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
        private FileService $fileService,
        private InstitutionContext $institutionContext,
    ) {}

    /**
     * Normalize bank or transfer reference numbers so spacing/casing differences match cleanly.
     */
    public function normalizeReference(?string $referenceNo): ?string
    {
        if ($referenceNo === null) {
            return null;
        }

        $collapsed = preg_replace('/\s+/', '', trim($referenceNo));
        if ($collapsed === null || $collapsed === '') {
            return null;
        }

        return mb_strtoupper($collapsed);
    }

    /**
     * Compute SHA-256 hash of the raw slip upload before image sanitization/re-encoding.
     */
    public function computeRawFileHash(UploadedFile|string $file): string
    {
        $realPath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        if (! is_string($realPath) || $realPath === '' || ! file_exists($realPath)) {
            throw new InvalidArgumentException(__('The uploaded payment slip file could not be read.'));
        }

        $hash = hash_file('sha256', $realPath);
        if ($hash === false) {
            throw new InvalidArgumentException(__('Unable to compute SHA-256 fingerprint for the payment slip.'));
        }

        return $hash;
    }

    /**
     * Detect duplicate payment slips by file SHA-256 hash or normalized bank reference number (§7.5).
     *
     * @return array{
     *     has_duplicate: bool,
     *     duplicate_type: string|null,
     *     reason: string|null,
     *     matched_payment: Payment|null
     * }
     */
    public function detectDuplicateSlip(
        int $institutionId,
        ?string $slipHash = null,
        ?string $referenceNo = null,
        ?int $studentId = null,
    ): array {
        if ($slipHash !== null && $slipHash !== '') {
            $hashMatch = Payment::withoutGlobalScope(InstitutionScope::class)
                ->with(['student', 'schoolClass'])
                ->where('institution_id', $institutionId)
                ->where('slip_hash', $slipHash)
                ->first();

            if ($hashMatch !== null) {
                return [
                    'has_duplicate' => true,
                    'duplicate_type' => 'file_hash',
                    'reason' => __('This exact payment slip file has already been uploaded (Payment #:id for :month).', [
                        'id' => $hashMatch->id,
                        'month' => $hashMatch->month->format('F Y'),
                    ]),
                    'matched_payment' => $hashMatch,
                ];
            }
        }

        $normalizedRef = $this->normalizeReference($referenceNo);
        if ($normalizedRef !== null) {
            $refMatch = Payment::withoutGlobalScope(InstitutionScope::class)
                ->with(['student', 'schoolClass'])
                ->where('institution_id', $institutionId)
                ->where('reference_no', $normalizedRef)
                ->where(function ($q) use ($studentId): void {
                    $q->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value]);
                    if ($studentId !== null) {
                        $q->orWhere('student_id', '!=', $studentId);
                    }
                })
                ->first();

            if ($refMatch !== null) {
                return [
                    'has_duplicate' => true,
                    'duplicate_type' => 'reference_no',
                    'reason' => __('Reference number ":ref" has already been used on Payment #:id.', [
                        'ref' => $normalizedRef,
                        'id' => $refMatch->id,
                    ]),
                    'matched_payment' => $refMatch,
                ];
            }
        }

        return [
            'has_duplicate' => false,
            'duplicate_type' => null,
            'reason' => null,
            'matched_payment' => null,
        ];
    }

    /**
     * Resolve effective fee status and latest payment slip record for a student, class, and month.
     *
     * @return array{
     *     status: PaymentStatus,
     *     latest_payment: Payment|null,
     *     calculation: array<string, mixed>
     * }
     */
    public function getStudentSlotStatus(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month,
        ?CarbonInterface $asOf = null,
    ): array {
        $calculation = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $month, $asOf);

        if ($calculation['is_exempt']) {
            return [
                'status' => PaymentStatus::FreeCard,
                'latest_payment' => null,
                'calculation' => $calculation,
            ];
        }

        $latestPayment = Payment::withoutGlobalScope(InstitutionScope::class)
            ->with('receipt')
            ->where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->where('class_id', $schoolClass->id)
            ->whereDate('month', $calculation['month_key'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->first();

        if ($latestPayment === null) {
            return [
                'status' => PaymentStatus::Unpaid,
                'latest_payment' => null,
                'calculation' => $calculation,
            ];
        }

        return [
            'status' => $latestPayment->status,
            'latest_payment' => $latestPayment,
            'calculation' => $calculation,
        ];
    }

    /**
     * Validate and submit a student's monthly payment slip for verification (status = pending).
     *
     * @throws DuplicatePaymentSlipException
     * @throws InvalidArgumentException
     */
    public function submitSlip(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month,
        UploadedFile|string $file,
        ?string $referenceNo = null,
        ?string $notes = null,
        ?User $actor = null,
    ): Payment {
        $institutionId = (int) $student->institution_id;

        if ($institutionId !== (int) $schoolClass->institution_id) {
            throw new InvalidArgumentException(__('Student and class must belong to the same institution.'));
        }

        if ($student->hasLeft()) {
            throw new InvalidArgumentException(__('Cannot submit fee payment slips for students whose enrollment has closed.'));
        }

        $isEnrolled = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('class_id', $schoolClass->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();

        if (! $isEnrolled) {
            throw new InvalidArgumentException(__('Student must hold an active enrollment in :class to submit a payment slip.', [
                'class' => $schoolClass->title,
            ]));
        }

        $fee = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $month);

        if ($fee['is_exempt']) {
            throw new InvalidArgumentException(__('No payment is required for :class in :month (covered by exemption or zero class fee).', [
                'class' => $schoolClass->title,
                'month' => $fee['month_label'],
            ]));
        }

        $existingActive = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('class_id', $schoolClass->id)
            ->whereDate('month', $fee['month_key'])
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value])
            ->first();

        if ($existingActive !== null) {
            if ($existingActive->isApproved()) {
                throw new InvalidArgumentException(__('Fees for :class (:month) are already paid and verified.', [
                    'class' => $schoolClass->title,
                    'month' => $fee['month_label'],
                ]));
            }

            throw new InvalidArgumentException(__('A payment slip for :class (:month) is already pending verification.', [
                'class' => $schoolClass->title,
                'month' => $fee['month_label'],
            ]));
        }

        $slipHash = $this->computeRawFileHash($file);
        $normalizedRef = $this->normalizeReference($referenceNo);

        $duplicate = $this->detectDuplicateSlip(
            institutionId: $institutionId,
            slipHash: $slipHash,
            referenceNo: $normalizedRef,
            studentId: $student->id,
        );

        if ($duplicate['has_duplicate']) {
            $duplicateReason = $duplicate['reason'] ?? (string) __('Duplicate payment slip detected.');
            $duplicateType = $duplicate['duplicate_type'] ?? 'hash';

            audit(
                'payment.duplicate_detected',
                "Blocked duplicate payment slip upload for {$student->full_name} ({$student->student_code}): {$duplicateReason}",
                $duplicate['matched_payment'],
                [
                    'student_id' => $student->id,
                    'class_id' => $schoolClass->id,
                    'month' => $fee['month_key'],
                    'duplicate_type' => $duplicateType,
                    'slip_hash' => $slipHash,
                    'reference_no' => $normalizedRef,
                ],
                $actor,
            );

            throw new DuplicatePaymentSlipException(
                $duplicateReason,
                $duplicateType,
                $duplicate['matched_payment'],
            );
        }

        $previousInstitution = $this->institutionContext->get();
        if ($previousInstitution === null || (int) $previousInstitution->id !== $institutionId) {
            $institutionModel = $student->institution;
            if ($institutionModel !== null) {
                $this->institutionContext->set($institutionModel);
            }
        }

        try {
            $payment = DB::transaction(function () use (
                $institutionId,
                $student,
                $schoolClass,
                $fee,
                $file,
                $slipHash,
                $normalizedRef,
                $notes,
                $actor,
            ): Payment {
                $fileAsset = $this->fileService->store(
                    file: $file,
                    purpose: 'payment_slip',
                    allowedTypes: ['pdf', 'jpg', 'jpeg', 'png'],
                    uploader: $actor,
                );

                $created = Payment::create([
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'class_id' => $schoolClass->id,
                    'month' => $fee['month_key'],
                    'base_amount' => $fee['base_fee'],
                    'discount_amount' => $fee['discount_total'],
                    'amount' => $fee['net_amount'],
                    'status' => PaymentStatus::Pending,
                    'slip_file_id' => $fileAsset->id,
                    'slip_hash' => $slipHash,
                    'reference_no' => $normalizedRef,
                    'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                    'submitted_by' => $actor?->id,
                    'submitted_at' => now(),
                ]);

                audit(
                    'payment.slip_uploaded',
                    "Uploaded payment slip for {$student->full_name} ({$student->student_code}) - {$schoolClass->title} ({$fee['month_label']})",
                    $created,
                    [
                        'student_id' => $student->id,
                        'class_id' => $schoolClass->id,
                        'month' => $fee['month_key'],
                        'amount' => $fee['net_amount'],
                        'slip_hash' => $slipHash,
                        'reference_no' => $normalizedRef,
                    ],
                    $actor,
                );

                return $created;
            });
        } finally {
            if ($previousInstitution !== null) {
                $this->institutionContext->set($previousInstitution);
            }
        }

        return $payment;
    }
}
