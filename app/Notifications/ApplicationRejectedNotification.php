<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Application $application,
        public string $reason
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable
            ? ['mail']
            : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->application->loadMissing(['schoolClass', 'institution']);
        $className = $this->application->schoolClass !== null ? $this->application->schoolClass->title : 'Class';
        $institutionName = $this->application->institution !== null ? $this->application->institution->name : (string) config('app.name', 'EduPortal');

        $recipientName = property_exists($notifiable, 'name') && ! empty($notifiable->name)
            ? (string) $notifiable->name
            : ($this->application->guardian_name ?: $this->application->student_full_name);

        return (new MailMessage)
            ->subject(__('Application Status Update [:appNum] - :class', [
                'appNum' => $this->application->application_number,
                'class' => $className,
            ]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->line(__("Thank you for your interest in ':class' at :institution.", [
                'class' => $className,
                'institution' => $institutionName,
            ]))
            ->line(__('After careful review of application :num for :student, the lecturer is unable to approve this admission at this time.', [
                'num' => $this->application->application_number,
                'student' => $this->application->student_full_name,
            ]))
            ->line(__('Reason: :reason', ['reason' => $this->reason]))
            ->line(__('If you have any questions or would like to discuss alternative classes or future batches, please feel free to contact our academic office.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->application->loadMissing('schoolClass');
        $className = $this->application->schoolClass !== null ? $this->application->schoolClass->title : 'Class';

        return [
            'type' => 'application.rejected',
            'title' => __('Application Not Approved'),
            'message' => __('Application :num for :student was rejected. Reason: :reason', [
                'num' => $this->application->application_number,
                'student' => $this->application->student_full_name,
                'reason' => $this->reason,
            ]),
            'application_id' => $this->application->id,
            'application_number' => $this->application->application_number,
            'class_id' => $this->application->class_id,
            'class_name' => $className,
            'student_name' => $this->application->student_full_name,
            'reason' => $this->reason,
        ];
    }
}
