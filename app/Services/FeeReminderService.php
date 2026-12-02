<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\FeeReminderLog;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FeeDueReminderNotification;
use App\Support\Scopes\InstitutionScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FeeReminderService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
        private NotificationService $notificationService,
    ) {}

    public function getReminderDaysBefore(int $institutionId): int
    {
        $setting = Setting::query()
            ->where('institution_id', $institutionId)
            ->where('key', 'fees.reminder_days_before')
            ->first();

        if ($setting !== null) {
            return max(0, (int) $setting->getTypedValue());
        }

        return max(0, (int) config('portal.fees.reminder_days_before', 3));
    }

    public function isWithinReminderWindow(
        int $institutionId,
        CarbonInterface|string $month,
        ?CarbonInterface $asOf = null,
        ?int $daysBeforeOverride = null,
    ): bool {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->feeCalculationService->normalizeMonth($month, $tz);
        $daysBefore = $daysBeforeOverride !== null ? max(0, $daysBeforeOverride) : $this->getReminderDaysBefore($institutionId);

        $checkAt = $asOf !== null
            ? Carbon::instance($asOf->toDateTimeImmutable())->setTimezone($tz)
            : Carbon::now($tz);

        $graceDays = $this->feeCalculationService->getGraceDays($institutionId);
        if ($graceDays > 0) {
            $graceEnd = $this->feeCalculationService->getGracePeriodEnd($monthStart, $institutionId);
            $windowStart = $graceEnd->copy()->subDays($daysBefore)->startOfDay();

            return $checkAt->betweenIncluded($windowStart, $graceEnd);
        }

        $windowStart = $monthStart->copy()->subDays($daysBefore)->startOfDay();
        $windowEnd = $monthStart->copy()->endOfMonth();

        return $checkAt->betweenIncluded($windowStart, $windowEnd);
    }

    /**
     * Build the list of unpaid/rejected/pending monthly enrollments and KPI totals for an institution (§7.5).
     *
     * @return array{
     *     month_key: string,
     *     month_label: string,
     *     summary: array{due_count: int, due_amount: float, unpaid_count: int, rejected_count: int, pending_count: int},
     *     slots: Collection<int, array<string, mixed>>
     * }
     */
    public function getUnpaidSlots(
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
        string $statusFilter = 'all_due',
        ?CarbonInterface $asOf = null,
    ): array {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->feeCalculationService->normalizeMonth($month, $tz);
        $monthKey = $monthStart->toDateString();
        $monthLabel = $monthStart->format('F Y');

        $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student.guardians.user', 'student.user', 'schoolClass'])
            ->where('institution_id', $institutionId)
            ->where('status', EnrollmentStatus::Active->value)
            ->when($classId !== null, fn (Builder $q) => $q->where('class_id', $classId))
            ->whereHas('schoolClass', fn (Builder $q) => $q->withoutGlobalScope(InstitutionScope::class)->where('fee_amount', '>', 0))
            ->whereHas('student', function (Builder $sq) use ($search): void {
                $sq->withoutGlobalScope(InstitutionScope::class)
                    ->whereNull('deleted_at')
                    ->whereIn('status', [StudentStatus::Active->value, StudentStatus::Registered->value]);

                if ($search !== null && trim($search) !== '') {
                    $tokens = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);
                    if ($tokens !== false) {
                        foreach ($tokens as $token) {
                            $term = '%'.$token.'%';
                            $sq->where(function (Builder $sub) use ($term): void {
                                $sub->where('first_name', 'like', $term)
                                    ->orWhere('last_name', 'like', $term)
                                    ->orWhere('student_code', 'like', $term);
                            });
                        }
                    }
                }
            })
            ->get();

        // Preload latest Payment per student:class for this month
        $paymentsBySlot = [];
        $monthPayments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereDate('month', $monthKey)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        foreach ($monthPayments as $payment) {
            $slotKey = "{$payment->student_id}:{$payment->class_id}";
            if (! isset($paymentsBySlot[$slotKey])) {
                $paymentsBySlot[$slotKey] = $payment;
            }
        }

        // Preload latest FeeReminderLog per student:class for this month
        $remindersBySlot = [];
        $monthReminders = FeeReminderLog::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereDate('month', $monthKey)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get();

        foreach ($monthReminders as $reminderLog) {
            $slotKey = "{$reminderLog->student_id}:{$reminderLog->class_id}";
            if (! isset($remindersBySlot[$slotKey])) {
                $remindersBySlot[$slotKey] = $reminderLog;
            }
        }

        $unpaidCount = 0;
        $rejectedCount = 0;
        $pendingCount = 0;
        $dueAmount = 0.0;
        $allEvaluated = [];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            $schoolClass = $enrollment->schoolClass;
            if ($student === null || $schoolClass === null) {
                continue;
            }

            $calc = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $monthStart, $asOf);
            if ($calc['is_exempt']) {
                continue;
            }

            $slotKey = "{$student->id}:{$schoolClass->id}";
            /** @var Payment|null $latestPayment */
            $latestPayment = $paymentsBySlot[$slotKey] ?? null;

            $effectiveStatus = $latestPayment !== null
                ? $latestPayment->status
                : PaymentStatus::Unpaid;

            if ($effectiveStatus === PaymentStatus::Paid) {
                continue;
            }

            if ($effectiveStatus === PaymentStatus::Pending) {
                $pendingCount++;
            } elseif ($effectiveStatus === PaymentStatus::Rejected) {
                $rejectedCount++;
                $dueAmount = round($dueAmount + $calc['net_amount'], 2);
            } else {
                $unpaidCount++;
                $dueAmount = round($dueAmount + $calc['net_amount'], 2);
            }

            $matchesFilter = match ($statusFilter) {
                'unpaid' => $effectiveStatus === PaymentStatus::Unpaid,
                'rejected' => $effectiveStatus === PaymentStatus::Rejected,
                'pending' => $effectiveStatus === PaymentStatus::Pending,
                default => in_array($effectiveStatus, [PaymentStatus::Unpaid, PaymentStatus::Rejected], true),
            };

            if (! $matchesFilter) {
                continue;
            }

            /** @var FeeReminderLog|null $lastReminder */
            $lastReminder = $remindersBySlot[$slotKey] ?? null;

            $allEvaluated[] = [
                'student' => $student,
                'school_class' => $schoolClass,
                'status' => $effectiveStatus,
                'latest_payment' => $latestPayment,
                'calculation' => $calc,
                'last_reminder' => $lastReminder,
            ];
        }

        usort($allEvaluated, function (array $a, array $b): int {
            return strcmp($a['student']->full_name, $b['student']->full_name)
                ?: strcmp($a['school_class']->title, $b['school_class']->title);
        });

        /** @var Collection<int, array<string, mixed>> $slots */
        $slots = collect($allEvaluated);

        return [
            'month_key' => $monthKey,
            'month_label' => $monthLabel,
            'summary' => [
                'due_count' => $unpaidCount + $rejectedCount,
                'due_amount' => $dueAmount,
                'unpaid_count' => $unpaidCount,
                'rejected_count' => $rejectedCount,
                'pending_count' => $pendingCount,
            ],
            'slots' => $slots,
        ];
    }

    /**
     * Dispatch idempotent due fee reminders across an institution's unpaid/rejected enrollments (§7.5).
     *
     * @return array{
     *     month_key: string,
     *     month_label: string,
     *     skipped_window: bool,
     *     due_slots_count: int,
     *     slots_notified: int,
     *     recipients_notified: int
     * }
     */
    public function sendRemindersForInstitution(
        int $institutionId,
        CarbonInterface|string|null $month = null,
        string $reminderType = 'due_reminder',
        bool $respectWindow = true,
        ?int $daysBeforeOverride = null,
        ?CarbonInterface $asOf = null,
        ?User $actor = null,
        bool $force = false,
    ): array {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $targetMonth = $month !== null && $month !== ''
            ? $this->feeCalculationService->normalizeMonth($month, $tz)
            : $this->feeCalculationService->normalizeMonth(
                $asOf !== null ? Carbon::instance($asOf->toDateTimeImmutable())->setTimezone($tz) : Carbon::now($tz),
                $tz
            );

        $monthKey = $targetMonth->toDateString();
        $monthLabel = $targetMonth->format('F Y');

        if ($respectWindow && ! $force && ! $this->isWithinReminderWindow($institutionId, $targetMonth, $asOf, $daysBeforeOverride)) {
            return [
                'month_key' => $monthKey,
                'month_label' => $monthLabel,
                'skipped_window' => true,
                'due_slots_count' => 0,
                'slots_notified' => 0,
                'recipients_notified' => 0,
            ];
        }

        $report = $this->getUnpaidSlots(
            institutionId: $institutionId,
            month: $targetMonth,
            statusFilter: 'all_due',
            asOf: $asOf,
        );

        $existingKeys = [];
        if (! $force) {
            $existingLogs = FeeReminderLog::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereDate('month', $monthKey)
                ->where('reminder_type', $reminderType)
                ->get();

            foreach ($existingLogs as $log) {
                $existingKeys["{$log->student_id}:{$log->class_id}"] = true;
            }
        }

        $slotsNotified = 0;
        $recipientsNotified = 0;

        foreach ($report['slots'] as $slot) {
            /** @var Student $student */
            $student = $slot['student'];
            /** @var SchoolClass $schoolClass */
            $schoolClass = $slot['school_class'];
            $slotKey = "{$student->id}:{$schoolClass->id}";

            if (! $force && isset($existingKeys[$slotKey])) {
                continue;
            }

            $sentCount = $this->dispatchReminderToSlot(
                student: $student,
                schoolClass: $schoolClass,
                calculation: $slot['calculation'],
                slotStatus: $slot['status'],
                latestPayment: $slot['latest_payment'],
                reminderType: $reminderType,
                actor: $actor,
            );

            $slotsNotified++;
            $recipientsNotified += $sentCount;
        }

        if ($slotsNotified > 0) {
            audit(
                'fee.reminders_dispatched',
                "Sent fee reminders for {$monthLabel}: {$slotsNotified} slot(s), {$recipientsNotified} recipient(s).",
                null,
                [
                    'institution_id' => $institutionId,
                    'month' => $monthKey,
                    'reminder_type' => $reminderType,
                    'slots_notified' => $slotsNotified,
                    'recipients_notified' => $recipientsNotified,
                ],
                $actor,
            );
        }

        return [
            'month_key' => $monthKey,
            'month_label' => $monthLabel,
            'skipped_window' => false,
            'due_slots_count' => $report['slots']->count(),
            'slots_notified' => $slotsNotified,
            'recipients_notified' => $recipientsNotified,
        ];
    }

    /**
     * Send a single immediate fee reminder for one student-class-month slot (e.g. from Admin/Cashier Unpaid UI).
     */
    public function sendReminderForSlot(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month,
        string $reminderType = 'manual',
        ?User $actor = null,
    ): int {
        $calc = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $month);
        if ($calc['is_exempt']) {
            return 0;
        }

        $latestPayment = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->where('class_id', $schoolClass->id)
            ->whereDate('month', $calc['month_key'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->first();

        $status = $latestPayment !== null ? $latestPayment->status : PaymentStatus::Unpaid;
        if (in_array($status, [PaymentStatus::Paid, PaymentStatus::Pending], true)) {
            return 0;
        }

        return $this->dispatchReminderToSlot(
            student: $student,
            schoolClass: $schoolClass,
            calculation: $calc,
            slotStatus: $status,
            latestPayment: $latestPayment,
            reminderType: $reminderType,
            actor: $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $calculation
     */
    private function dispatchReminderToSlot(
        Student $student,
        SchoolClass $schoolClass,
        array $calculation,
        PaymentStatus $slotStatus,
        ?Payment $latestPayment,
        string $reminderType,
        ?User $actor,
    ): int {
        $recipients = $this->resolveRecipients($student);
        $monthKey = (string) $calculation['month_key'];
        $monthLabel = (string) $calculation['month_label'];
        $netAmount = (float) $calculation['net_amount'];
        /** @var Carbon $graceEndsOn */
        $graceEndsOn = $calculation['grace_ends_on'];
        $graceEndsFormatted = $graceEndsOn->format('Y-m-d');
        $rejectReason = $slotStatus === PaymentStatus::Rejected ? $latestPayment?->reject_reason : null;

        $url = route('student.fees', [
            'student' => $student->id,
            'class_id' => $schoolClass->id,
            'month' => $monthKey,
        ]);

        foreach ($recipients as $recipient) {
            $recipient->notify(new FeeDueReminderNotification(
                student: $student,
                schoolClass: $schoolClass,
                monthKey: $monthKey,
                monthLabel: $monthLabel,
                netAmount: $netAmount,
                graceEndsFormatted: $graceEndsFormatted,
                slotStatus: $slotStatus,
                rejectReason: $rejectReason,
            ));

            if (! empty($recipient->phone)) {
                $this->notificationService->send(
                    user: $recipient,
                    eventType: 'fee_due',
                    title: (string) __('Monthly Fee Reminder'),
                    message: (string) __('Fee of :amount due for :student in :class (:month). Grace ends :date.', [
                        'amount' => number_format($netAmount, 2),
                        'student' => $student->full_name,
                        'class' => $schoolClass->title,
                        'month' => $monthLabel,
                        'date' => $graceEndsFormatted,
                    ]),
                    data: [
                        'student_id' => $student->id,
                        'class_id' => $schoolClass->id,
                        'month' => $monthKey,
                        'amount' => $netAmount,
                    ],
                    url: $url,
                    overrideChannels: ['sms'],
                );
            }
        }

        FeeReminderLog::withoutGlobalScope(InstitutionScope::class)->updateOrCreate(
            [
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'class_id' => $schoolClass->id,
                'month' => $monthKey,
                'reminder_type' => $reminderType,
            ],
            [
                'recipients_count' => $recipients->count(),
                'sent_at' => now(),
                'sent_by' => $actor?->id,
            ]
        );

        return $recipients->count();
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveRecipients(Student $student): Collection
    {
        $student->loadMissing(['user', 'guardians.user']);

        $users = collect();
        if ($student->user !== null) {
            $users->push($student->user);
        }

        foreach ($student->guardians as $guardian) {
            if ($guardian->user !== null) {
                $users->push($guardian->user);
            }
        }

        /** @var Collection<int, User> $unique */
        $unique = $users->unique('id')->values();

        return $unique;
    }
}
