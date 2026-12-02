<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentApprovedNotification extends Notification implements ShouldQueue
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
        $this->payment->loadMissing(['student', 'schoolClass', 'reviewedBy', 'receipt']);

        $student = $this->payment->student;
        $schoolClass = $this->payment->schoolClass;
        $receipt = $this->payment->receipt;
        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $studentCode = $student !== null ? $student->student_code : (string) __('N/A');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Class');
        $monthLabel = $this->payment->month->format('F Y');
        $amountFormatted = number_format((float) $this->payment->amount, 2);

        $mail = (new MailMessage)
            ->subject(__('Payment Verified: :class (:month)', [
                'class' => $classTitle,
                'month' => $monthLabel,
            ]))
            ->greeting(__('Dear :name,', ['name' => $notifiable->name]))
            ->line(__('Your monthly payment slip has been verified and approved.'))
            ->line(__('Student: :student (:code)', ['student' => $studentName, 'code' => $studentCode]))
            ->line(__('Class: :class', ['class' => $classTitle]))
            ->line(__('Billing Month: :month', ['month' => $monthLabel]))
            ->line(__('Verified Amount: :amount', ['amount' => $amountFormatted]));

        if ($receipt !== null) {
            $mail->line(__('Official Receipt Number: :number', ['number' => $receipt->number]));
        }

        if (! empty($this->payment->reference_no)) {
            $mail->line(__('Reference No: :ref', ['ref' => $this->payment->reference_no]));
        }

        $actionUrl = $receipt !== null
            ? route('finance.receipts.download', $receipt)
            : route('student.fees', [
                'class_id' => $this->payment->class_id,
                'month' => $this->payment->month->toDateString(),
            ]);

        $actionText = $receipt !== null
            ? __('Download Official Receipt (PDF)')
            : __('View Fees & Payment History');

        return $mail
            ->action($actionText, $actionUrl)
            ->line(__('All lecture materials and fee clearance benefits for :month are now unlocked.', ['month' => $monthLabel]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $this->payment->loadMissing(['student', 'schoolClass', 'receipt']);

        $student = $this->payment->student;
        $schoolClass = $this->payment->schoolClass;
        $receipt = $this->payment->receipt;
        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Class');
        $monthLabel = $this->payment->month->format('F Y');

        return [
            'type' => 'payment_approved',
            'payment_id' => $this->payment->id,
            'receipt_id' => $receipt?->id,
            'receipt_number' => $receipt?->number,
            'student_id' => $this->payment->student_id,
            'student_name' => $studentName,
            'class_id' => $this->payment->class_id,
            'class_title' => $classTitle,
            'month' => $this->payment->month->toDateString(),
            'amount' => (float) $this->payment->amount,
            'reference_no' => $this->payment->reference_no,
            'message' => __('Payment of :amount for :student in :class (:month) has been approved.:receipt', [
                'amount' => number_format((float) $this->payment->amount, 2),
                'student' => $studentName,
                'class' => $classTitle,
                'month' => $monthLabel,
                'receipt' => $receipt !== null ? ' '.__('Receipt: :num', ['num' => $receipt->number]) : '',
            ]),
        ];
    }
}
