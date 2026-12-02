<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentApprovedNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentVerificationService
{
    public function __construct(
        private NotificationService $notificationService,
        private FeeCalculationService $feeCalculationService,
        private ReceiptService $receiptService,
    ) {}

    /**
     * Build filtered verification queue query for cashiers and administrators (§7.5).
     *
     * @return Builder<Payment>
     */
    public function buildVerificationQueueQuery(
        int $institutionId,
        ?string $status = 'pending',
        ?int $classId = null,
        ?string $monthKey = null,
        ?string $search = null,
    ): Builder {
        return Payment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student.guardians.user', 'schoolClass', 'slipFile', 'receipt.pdfFile', 'submittedBy', 'reviewedBy'])
            ->where('institution_id', $institutionId)
            ->when($status !== null && $status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_id', $classId))
            ->when($monthKey !== null && $monthKey !== '', function (Builder $q) use ($monthKey, $institutionId): void {
                $normalized = $this->feeCalculationService->normalizeMonth(
                    $monthKey,
                    $this->feeCalculationService->resolveInstitutionTimezone($institutionId)
                );
                $q->whereDate('month', $normalized->toDateString());
            })
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $cleanSearch = trim($search);
                $refSearch = '%'.mb_strtoupper((string) preg_replace('/\s+/', '', $cleanSearch)).'%';
                $tokens = preg_split('/\s+/', $cleanSearch, -1, PREG_SPLIT_NO_EMPTY);

                $q->where(function (Builder $outer) use ($tokens, $refSearch): void {
                    $outer->where('reference_no', 'like', $refSearch);

                    if ($tokens !== false && ! empty($tokens)) {
                        $outer->orWhereHas('student', function (Builder $sq) use ($tokens): void {
                            foreach ($tokens as $token) {
                                $t = '%'.$token.'%';
                                $sq->where(function (Builder $sub) use ($t): void {
                                    $sub->where('first_name', 'like', $t)
                                        ->orWhere('last_name', 'like', $t)
                                        ->orWhere('student_code', 'like', $t);
                                });
                            }
                        });
                    }
                });
            })
            ->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 1 ELSE 2 END', [
                PaymentStatus::Pending->value,
                PaymentStatus::Rejected->value,
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');
    }

    /**
     * Compute real-time finance queue KPIs for an institution.
     *
     * @return array{
     *     pending_count: int,
     *     approved_today_count: int,
     *     approved_today_amount: float,
     *     month_collected_amount: float,
     *     rejected_count: int
     * }
     */
    public function getQueueMetrics(int $institutionId, ?string $monthKey = null): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $todayStart = Carbon::now($tz)->startOfDay()->setTimezone('UTC');
        $todayEnd = Carbon::now($tz)->endOfDay()->setTimezone('UTC');

        $targetMonth = ($monthKey !== null && $monthKey !== '')
            ? $this->feeCalculationService->normalizeMonth($monthKey, $tz)
            : $this->feeCalculationService->normalizeMonth(Carbon::now($tz), $tz);

        $pendingCount = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Pending->value)
            ->count();

        $approvedTodayQuery = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('reviewed_at', [$todayStart, $todayEnd]);

        $approvedTodayCount = (clone $approvedTodayQuery)->count();
        $approvedTodayAmount = round((float) (clone $approvedTodayQuery)->sum('amount'), 2);

        $monthCollectedAmount = round((float) Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Paid->value)
            ->whereDate('month', $targetMonth->toDateString())
            ->sum('amount'), 2);

        $rejectedCount = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Rejected->value)
            ->count();

        return [
            'pending_count' => $pendingCount,
            'approved_today_count' => $approvedTodayCount,
            'approved_today_amount' => $approvedTodayAmount,
            'month_collected_amount' => $monthCollectedAmount,
            'rejected_count' => $rejectedCount,
        ];
    }

    /**
     * Approve a pending payment slip, record reviewer audit metadata, and notify recipients (§7.5).
     *
     * @throws InvalidArgumentException
     */
    public function approve(Payment $payment, User $reviewer, ?string $reviewNote = null): Payment
    {
        $this->guardReviewerContext($payment, $reviewer);

        if ($payment->status !== PaymentStatus::Pending) {
            throw new InvalidArgumentException(__('Only pending payment slips can be approved.'));
        }

        $cleanNote = $reviewNote !== null && trim($reviewNote) !== '' ? trim($reviewNote) : null;

        /** @var Payment $updated */
        $updated = DB::transaction(function () use ($payment, $reviewer, $cleanNote): Payment {
            $notes = $payment->notes;
            if ($cleanNote !== null) {
                $notes = ! empty($notes) ? $notes."\n[Cashier Note]: ".$cleanNote : '[Cashier Note]: '.$cleanNote;
            }

            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'reject_reason' => null,
                'notes' => $notes,
            ])->save();

            $payment->loadMissing(['student', 'schoolClass']);
            $student = $payment->student;
            $schoolClass = $payment->schoolClass;
            $studentLabel = $student !== null ? "{$student->full_name} ({$student->student_code})" : "Student #{$payment->student_id}";
            $classLabel = $schoolClass !== null ? $schoolClass->title : "Class #{$payment->class_id}";

            $receipt = $this->receiptService->generateForPayment($payment);

            audit(
                'payment.approved',
                "Approved payment #{$payment->id} for {$studentLabel} - {$classLabel} ({$payment->month->format('F Y')})",
                $payment,
                [
                    'student_id' => $payment->student_id,
                    'class_id' => $payment->class_id,
                    'month' => $payment->month->toDateString(),
                    'amount' => (float) $payment->amount,
                    'reference_no' => $payment->reference_no,
                    'receipt_number' => $receipt->number,
                    'review_note' => $cleanNote,
                ],
                $reviewer,
            );

            $fresh = $payment->fresh(['student.guardians.user', 'student.user', 'schoolClass', 'slipFile', 'submittedBy', 'reviewedBy']) ?? $payment;
            $fresh->setRelation('receipt', $receipt);

            return $fresh;
        });

        $this->dispatchDecisionNotifications($updated, approved: true);

        return $updated;
    }

    /**
     * Reject a pending payment slip with a mandatory reason, record audit metadata, and notify recipients (§7.5).
     *
     * @throws InvalidArgumentException
     */
    public function reject(Payment $payment, User $reviewer, string $reason): Payment
    {
        $this->guardReviewerContext($payment, $reviewer);

        if ($payment->status !== PaymentStatus::Pending) {
            throw new InvalidArgumentException(__('Only pending payment slips can be rejected.'));
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException(__('A rejection reason is required when rejecting a payment slip (§7.5).'));
        }

        /** @var Payment $updated */
        $updated = DB::transaction(function () use ($payment, $reviewer, $cleanReason): Payment {
            $payment->forceFill([
                'status' => PaymentStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'reject_reason' => $cleanReason,
            ])->save();

            $payment->loadMissing(['student', 'schoolClass']);
            $student = $payment->student;
            $schoolClass = $payment->schoolClass;
            $studentLabel = $student !== null ? "{$student->full_name} ({$student->student_code})" : "Student #{$payment->student_id}";
            $classLabel = $schoolClass !== null ? $schoolClass->title : "Class #{$payment->class_id}";

            audit(
                'payment.rejected',
                "Rejected payment #{$payment->id} for {$studentLabel} - {$classLabel} ({$payment->month->format('F Y')}): {$cleanReason}",
                $payment,
                [
                    'student_id' => $payment->student_id,
                    'class_id' => $payment->class_id,
                    'month' => $payment->month->toDateString(),
                    'amount' => (float) $payment->amount,
                    'reference_no' => $payment->reference_no,
                    'reject_reason' => $cleanReason,
                ],
                $reviewer,
            );

            return $payment->fresh(['student.guardians.user', 'student.user', 'schoolClass', 'slipFile', 'submittedBy', 'reviewedBy']) ?? $payment;
        });

        $this->dispatchDecisionNotifications($updated, approved: false);

        return $updated;
    }

    private function guardReviewerContext(Payment $payment, User $reviewer): void
    {
        if ($reviewer->institution_id !== null && (int) $reviewer->institution_id !== (int) $payment->institution_id) {
            throw new InvalidArgumentException(__('Reviewers cannot verify payment slips from another institution.'));
        }
    }

    private function dispatchDecisionNotifications(Payment $payment, bool $approved): void
    {
        $recipients = $this->resolveNotificationRecipients($payment);
        if ($recipients->isEmpty()) {
            return;
        }

        $student = $payment->student;
        $schoolClass = $payment->schoolClass;
        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Class');
        $monthLabel = $payment->month->format('F Y');
        $url = route('student.fees', [
            'class_id' => $payment->class_id,
            'month' => $payment->month->toDateString(),
        ]);

        foreach ($recipients as $recipient) {
            if ($approved) {
                $recipient->notify(new PaymentApprovedNotification($payment));
            } else {
                $recipient->notify(new PaymentRejectedNotification($payment));
            }

            if (! empty($recipient->phone)) {
                $eventType = $approved ? 'payment_approved' : 'payment_rejected';
                $title = $approved
                    ? (string) __('Payment Verified')
                    : (string) __('Payment Slip Rejected');
                $message = $approved
                    ? (string) __('Payment for :student (:class, :month) verified.', [
                        'student' => $studentName,
                        'class' => $classTitle,
                        'month' => $monthLabel,
                    ])
                    : (string) __('Slip for :student (:class, :month) rejected: :reason', [
                        'student' => $studentName,
                        'class' => $classTitle,
                        'month' => $monthLabel,
                        'reason' => $payment->reject_reason ?? '',
                    ]);

                $this->notificationService->send(
                    user: $recipient,
                    eventType: $eventType,
                    title: $title,
                    message: $message,
                    data: [
                        'payment_id' => $payment->id,
                        'student_id' => $payment->student_id,
                        'class_id' => $payment->class_id,
                        'month' => $payment->month->toDateString(),
                    ],
                    url: $url,
                    overrideChannels: ['sms'],
                );
            }
        }
    }

    /**
     * Collect distinct notification users across student account, linked guardians, and original submitter.
     *
     * @return Collection<int, User>
     */
    private function resolveNotificationRecipients(Payment $payment): Collection
    {
        $payment->loadMissing(['student.user', 'student.guardians.user', 'submittedBy']);

        $users = collect();
        $student = $payment->student;

        if ($student !== null) {
            if ($student->user !== null) {
                $users->push($student->user);
            }

            foreach ($student->guardians as $guardian) {
                if ($guardian->user !== null) {
                    $users->push($guardian->user);
                }
            }
        }

        if ($payment->submittedBy !== null && $payment->submittedBy->hasAnyRole(['student', 'parent'])) {
            $users->push($payment->submittedBy);
        }

        /** @var Collection<int, User> $unique */
        $unique = $users->unique('id')->values();

        return $unique;
    }
}
