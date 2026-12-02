<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\PaymentStatus;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FeeDueReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Student $student,
        public SchoolClass $schoolClass,
        public string $monthKey,
        public string $monthLabel,
        public float $netAmount,
        public string $graceEndsFormatted,
        public PaymentStatus $slotStatus,
        public ?string $rejectReason = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $amountFormatted = number_format($this->netAmount, 2);
        $subject = $this->slotStatus === PaymentStatus::Rejected
            ? __('Action Required: Re-upload Rejected Payment Slip - :class (:month)', [
                'class' => $this->schoolClass->title,
                'month' => $this->monthLabel,
            ])
            : __('Monthly Fee Reminder: :class (:month)', [
                'class' => $this->schoolClass->title,
                'month' => $this->monthLabel,
            ]);

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting(__('Dear :name,', ['name' => $notifiable->name]))
            ->line(__('This is a friendly reminder regarding outstanding monthly tuition fees.'))
            ->line(__('Student: :student (:code)', [
                'student' => $this->student->full_name,
                'code' => $this->student->student_code,
            ]))
            ->line(__('Class: :class', ['class' => $this->schoolClass->title]))
            ->line(__('Billing Month: :month', ['month' => $this->monthLabel]))
            ->line(__('Net Amount Due: :amount', ['amount' => $amountFormatted]))
            ->line(__('Grace Period Ends: :date', ['date' => $this->graceEndsFormatted]));

        if ($this->slotStatus === PaymentStatus::Rejected && ! empty($this->rejectReason)) {
            $mail->line(__('Previous Slip Rejected Reason: :reason', ['reason' => $this->rejectReason]));
        }

        return $mail
            ->action(__('Upload Payment Slip'), route('student.fees', [
                'class_id' => $this->schoolClass->id,
                'month' => $this->monthKey,
            ]))
            ->line(__('Please upload a clear bank deposit slip before access to monthly materials is locked.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'type' => 'fee_due',
            'student_id' => $this->student->id,
            'student_name' => $this->student->full_name,
            'student_code' => $this->student->student_code,
            'class_id' => $this->schoolClass->id,
            'class_title' => $this->schoolClass->title,
            'month' => $this->monthKey,
            'amount' => $this->netAmount,
            'status' => $this->slotStatus->value,
            'grace_ends_on' => $this->graceEndsFormatted,
            'message' => __('Monthly fee of :amount is due for :student in :class (:month).', [
                'amount' => number_format($this->netAmount, 2),
                'student' => $this->student->full_name,
                'class' => $this->schoolClass->title,
                'month' => $this->monthLabel,
            ]),
        ];
    }
}
