<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentRegisteredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $classNames
     */
    public function __construct(
        public Student $student,
        public array $classNames = []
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
        $this->student->loadMissing('institution');
        $institutionName = $this->student->institution !== null ? $this->student->institution->name : (string) config('app.name', 'EduPortal');

        $recipientName = property_exists($notifiable, 'name') && ! empty($notifiable->name)
            ? (string) $notifiable->name
            : $this->student->full_name;

        $classesList = ! empty($this->classNames)
            ? implode(', ', $this->classNames)
            : __('Enrolled Classes');

        return (new MailMessage)
            ->subject(__('Welcome to :institution - Official Student Registration & ID [:id]', [
                'institution' => $institutionName,
                'id' => $this->student->student_code,
            ]))
            ->greeting(__('Hello :name,', ['name' => $recipientName]))
            ->line(__('Congratulations! Student registration has been officially approved and completed at :institution.', [
                'institution' => $institutionName,
            ]))
            ->line(__('Unique Student ID: :id', ['id' => $this->student->student_code]))
            ->line(__('Student Name: :name', ['name' => $this->student->full_name]))
            ->line(__('Enrolled Class(es): :classes', ['classes' => $classesList]))
            ->line(__('Your student profile is now registered (§5.3). Your printable student ID card and attendance QR pass are being generated.'))
            ->line(__('Please present your Student ID when uploading fee slips or at the institutional office.'))
            ->action(__('Access Student Portal'), route('login'))
            ->line(__('Thank you for choosing :institution for your academic journey.', ['institution' => $institutionName]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->student->loadMissing('institution');
        $institutionName = $this->student->institution !== null ? $this->student->institution->name : (string) config('app.name', 'EduPortal');

        return [
            'type' => 'student.registered',
            'title' => __('Official Student Registration Complete'),
            'message' => __('Registration completed for :name. Unique Student ID: :id', [
                'name' => $this->student->full_name,
                'id' => $this->student->student_code,
            ]),
            'student_id' => $this->student->id,
            'student_code' => $this->student->student_code,
            'institution_name' => $institutionName,
            'action_url' => route('login'),
        ];
    }
}
