<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\FreeCard;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FreeCardReviewReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public FreeCard $freeCard,
        public int $daysRemaining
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
        $student = $this->freeCard->student;
        $studentName = $student !== null ? $student->full_name : __('Enrolled Student');
        $studentCode = $student !== null ? $student->student_code : __('N/A');
        $typeLabel = $this->freeCard->type->label();
        $schoolClass = $this->freeCard->schoolClass;
        $classTitle = $schoolClass !== null ? $schoolClass->title : __('All Enrolled Classes');
        $reviewDate = $this->freeCard->review_on?->format('Y-m-d') ?? __('Unscheduled');

        $urgency = $this->daysRemaining <= 0
            ? __('Review is OVERDUE (was scheduled for :date)', ['date' => $reviewDate])
            : __('Review scheduled in :days days (:date)', ['days' => $this->daysRemaining, 'date' => $reviewDate]);

        return (new MailMessage)
            ->subject(__('Action Required: Free Card Review Reminder - :student (:code)', [
                'student' => $studentName,
                'code' => $studentCode,
            ]))
            ->greeting(__('Dear Administrator,'))
            ->line(__('This is an automated reminder that a student fee concession card requires administrative review.'))
            ->line(__('Student: :student (:code)', ['student' => $studentName, 'code' => $studentCode]))
            ->line(__('Concession Type: :type', ['type' => $typeLabel]))
            ->line(__('Scope: :class', ['class' => $classTitle]))
            ->line(__('Reason: :reason', ['reason' => $this->freeCard->reason]))
            ->line(__('Review Status: :urgency', ['urgency' => $urgency]))
            ->action(__('Open Free Card Review Queue'), route('admin.free-cards.index'))
            ->line(__('Review or renew this concession to maintain uninterrupted academic access or transition the student back to standard fee gating.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $schoolClass = $this->freeCard->schoolClass;

        return [
            'type' => 'free_card_review_reminder',
            'free_card_id' => $this->freeCard->id,
            'student_id' => $this->freeCard->student_id,
            'student_name' => $this->freeCard->student?->full_name,
            'student_code' => $this->freeCard->student?->student_code,
            'concession_type' => $this->freeCard->type->value,
            'class_id' => $this->freeCard->class_id,
            'class_title' => $schoolClass !== null ? $schoolClass->title : 'All Classes',
            'review_on' => $this->freeCard->review_on?->format('Y-m-d'),
            'days_remaining' => $this->daysRemaining,
            'message' => __('Free card for :student (:code) is due for review on :date.', [
                'student' => $this->freeCard->student?->full_name,
                'code' => $this->freeCard->student?->student_code,
                'date' => $this->freeCard->review_on?->format('Y-m-d') ?? '',
            ]),
        ];
    }
}
