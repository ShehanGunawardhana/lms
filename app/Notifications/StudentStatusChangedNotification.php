<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Student $student,
        public StudentStatus $fromStatus,
        public StudentStatus $toStatus,
        public string $reason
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
        $studentName = $this->student->full_name;
        $studentCode = $this->student->student_code;
        $newLabel = $this->toStatus->label();

        $subject = match ($this->toStatus) {
            StudentStatus::Suspended => __('Important Notice: Student Enrollment Suspended - :student (:code)', [
                'student' => $studentName,
                'code' => $studentCode,
            ]),
            StudentStatus::Left => __('Student Withdrawal Confirmation - :student (:code)', [
                'student' => $studentName,
                'code' => $studentCode,
            ]),
            StudentStatus::Active => __('Student Enrollment Activated - :student (:code)', [
                'student' => $studentName,
                'code' => $studentCode,
            ]),
            default => __('Student Status Updated (:status) - :student (:code)', [
                'status' => $newLabel,
                'student' => $studentName,
                'code' => $studentCode,
            ]),
        };

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting(__('Dear :name,', ['name' => $notifiable->name]))
            ->line(__('This is an official notification regarding the academic status of :student (:code).', [
                'student' => $studentName,
                'code' => $studentCode,
            ]))
            ->line(__('Previous Status: :from', ['from' => $this->fromStatus->label()]))
            ->line(__('Current Status: :to', ['to' => $newLabel]))
            ->line(__('Reason / Notes: :reason', ['reason' => $this->reason]));

        if ($this->toStatus === StudentStatus::Suspended) {
            $mail->line(__('While suspended, portal access and QR attendance check-ins are temporarily paused. Please contact the administration office for further details.'));
        } elseif ($this->toStatus === StudentStatus::Left) {
            $mail->line(__('This withdrawal has closed active class enrollments and permanently deactivated the student ID QR pass.'));
        } elseif ($this->toStatus === StudentStatus::Active) {
            $mail->line(__('Your active student access and enrollment privileges are now active.'));
        }

        return $mail->action(__('View Portal'), url('/dashboard'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'type' => 'student_status_changed',
            'student_id' => $this->student->id,
            'student_name' => $this->student->full_name,
            'student_code' => $this->student->student_code,
            'from_status' => $this->fromStatus->value,
            'to_status' => $this->toStatus->value,
            'reason' => $this->reason,
            'message' => __('Student :student (:code) status changed from :from to :to: :reason', [
                'student' => $this->student->full_name,
                'code' => $this->student->student_code,
                'from' => $this->fromStatus->label(),
                'to' => $this->toStatus->label(),
                'reason' => $this->reason,
            ]),
        ];
    }
}
