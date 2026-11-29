<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Application $application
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

        $mail = (new MailMessage)
            ->subject(__('Application Approved [:appNum] - :class', [
                'appNum' => $this->application->application_number,
                'class' => $className,
            ]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->line(__("We are pleased to inform you that your admission application for ':class' at :institution has been reviewed and approved by the lecturer.", [
                'class' => $className,
                'institution' => $institutionName,
            ]))
            ->line(__('Application Reference: :num', ['num' => $this->application->application_number]))
            ->line(__('Student Name: :student', ['student' => $this->application->student_full_name]));

        if ($this->application->decision_reason) {
            $mail->line(__('Lecturer Remarks: ":remarks"', ['remarks' => $this->application->decision_reason]));
        }

        $mail->line(__('Your application has now progressed to the Academic Administration Office for student record registration, unique Student ID allocation, and official ID card preparation (§5.3).'))
            ->line(__('You will be notified once registration is complete and when schedule and fee details are finalized.'));

        return $mail;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->application->loadMissing('schoolClass');
        $className = $this->application->schoolClass !== null ? $this->application->schoolClass->title : 'Class';

        return [
            'type' => 'application.approved',
            'title' => __('Application Approved by Lecturer'),
            'message' => __('Application :num for :student was approved by the lecturer.', [
                'num' => $this->application->application_number,
                'student' => $this->application->student_full_name,
            ]),
            'application_id' => $this->application->id,
            'application_number' => $this->application->application_number,
            'class_id' => $this->application->class_id,
            'class_name' => $className,
            'student_name' => $this->application->student_full_name,
        ];
    }
}
