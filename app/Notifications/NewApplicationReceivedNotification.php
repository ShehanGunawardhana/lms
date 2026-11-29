<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

class NewApplicationReceivedNotification extends Notification implements ShouldQueue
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
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->application->loadMissing('schoolClass');
        $className = $this->application->schoolClass !== null ? $this->application->schoolClass->title : 'Class';
        $lecturerName = property_exists($notifiable, 'name') ? (string) $notifiable->name : 'Lecturer';
        $studentName = $this->application->student_full_name;

        $mail = (new MailMessage)
            ->subject(__('New Student Application [:appNum] - :class', [
                'appNum' => $this->application->application_number,
                'class' => $className,
            ]))
            ->greeting(__('Hello :name,', ['name' => $lecturerName]))
            ->line(__("A new prospective student has submitted an admission application for your class ':class'.", ['class' => $className]))
            ->line(__('Application Number: :num', ['num' => $this->application->application_number]))
            ->line(__('Student Name: :name', ['name' => $studentName]))
            ->line(__('Guardian: :guardian (:rel) - Phone: :phone', [
                'guardian' => $this->application->guardian_name,
                'rel' => $this->application->guardian_relationship,
                'phone' => $this->application->guardian_phone,
            ]));

        if ($this->application->notes) {
            $mail->line(__('Applicant Notes: ":notes"', ['notes' => $this->application->notes]));
        }

        $mail->line(__('You can review, approve, or reject this application in your academic teaching portal.'))
            ->action(__('View Applications Queue'), Route::has('teacher.applications.index') ? route('teacher.applications.index') : route('public.classes'));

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
            'type' => 'application.received',
            'title' => __('New Class Application Received'),
            'message' => __('New application :num received from :student for :class.', [
                'num' => $this->application->application_number,
                'student' => $this->application->student_full_name,
                'class' => $className,
            ]),
            'application_id' => $this->application->id,
            'application_number' => $this->application->application_number,
            'class_id' => $this->application->class_id,
            'student_name' => $this->application->student_full_name,
        ];
    }
}
