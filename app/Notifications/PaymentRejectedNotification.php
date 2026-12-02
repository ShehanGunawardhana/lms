<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Payment $payment,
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
        $this->payment->loadMissing(['student', 'schoolClass']);

        $student = $this->payment->student;
        $schoolClass = $this->payment->schoolClass;
        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $studentCode = $student !== null ? $student->student_code : (string) __('N/A');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Class');
        $monthLabel = $this->payment->month->format('F Y');
        $reason = $this->payment->reject_reason ?? (string) __('Slip could not be verified.');

        return (new MailMessage)
            ->subject(__('Action Required: Payment Slip Rejected - :class (:month)', [
                'class' => $classTitle,
                'month' => $monthLabel,
            ]))
            ->greeting(__('Dear :name,', ['name' => $notifiable->name]))
            ->line(__('Your submitted payment slip was rejected during verification.'))
            ->line(__('Student: :student (:code)', ['student' => $studentName, 'code' => $studentCode]))
            ->line(__('Class: :class', ['class' => $classTitle]))
            ->line(__('Billing Month: :month', ['month' => $monthLabel]))
            ->line(__('Amount Submitted: :amount', ['amount' => number_format((float) $this->payment->amount, 2)]))
            ->line(__('Rejection Reason: :reason', ['reason' => $reason]))
            ->action(__('Upload Corrected Payment Slip'), route('student.fees', [
                'class_id' => $this->payment->class_id,
                'month' => $this->payment->month->toDateString(),
            ]))
            ->line(__('Please upload a clear and valid payment slip to avoid interruption of access.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $this->payment->loadMissing(['student', 'schoolClass']);

        $student = $this->payment->student;
        $schoolClass = $this->payment->schoolClass;
        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Class');
        $monthLabel = $this->payment->month->format('F Y');
        $reason = $this->payment->reject_reason ?? '';

        return [
            'type' => 'payment_rejected',
            'payment_id' => $this->payment->id,
            'student_id' => $this->payment->student_id,
            'student_name' => $studentName,
            'class_id' => $this->payment->class_id,
            'class_title' => $classTitle,
            'month' => $this->payment->month->toDateString(),
            'amount' => (float) $this->payment->amount,
            'reject_reason' => $reason,
            'message' => __('Payment slip for :student in :class (:month) was rejected: :reason', [
                'student' => $studentName,
                'class' => $classTitle,
                'month' => $monthLabel,
                'reason' => $reason,
            ]),
        ];
    }
}
