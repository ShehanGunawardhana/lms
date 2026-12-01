<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ParentAbsenceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public AttendanceRecord $attendanceRecord,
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
        $this->attendanceRecord->loadMissing(['student', 'session.schoolClass']);

        $student = $this->attendanceRecord->student;
        $session = $this->attendanceRecord->session;
        $schoolClass = $session?->schoolClass;

        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $studentCode = $student !== null ? $student->student_code : (string) __('N/A');
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Scheduled Class');
        $sessionDate = $session?->date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $sessionTime = $session !== null
            ? substr((string) $session->starts_at, 0, 5).' - '.substr((string) $session->ends_at, 0, 5)
            : '';

        $mail = (new MailMessage)
            ->subject(__('Absence Alert: :student missed :class (:date)', [
                'student' => $studentName,
                'class' => $classTitle,
                'date' => $sessionDate,
            ]))
            ->greeting(__('Dear :name,', ['name' => $notifiable->name]))
            ->line(__('This is an automated attendance notice to inform you that your ward was marked absent for a scheduled class session.'))
            ->line(__('Student: :student (:code)', ['student' => $studentName, 'code' => $studentCode]))
            ->line(__('Class: :class', ['class' => $classTitle]))
            ->line(__('Session Date: :date :time', ['date' => $sessionDate, 'time' => $sessionTime !== '' ? "({$sessionTime})" : '']));

        if (! empty($this->attendanceRecord->manual_reason)) {
            $mail->line(__('Recorded Note: :note', ['note' => $this->attendanceRecord->manual_reason]));
        }

        return $mail
            ->action(__('Open Parent Portal'), route('parent.dashboard'))
            ->line(__('If this absence was planned or due to an emergency, please contact the institution office to have the record marked as excused.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $this->attendanceRecord->loadMissing(['student', 'session.schoolClass']);

        $student = $this->attendanceRecord->student;
        $session = $this->attendanceRecord->session;
        $schoolClass = $session?->schoolClass;

        $studentName = $student !== null ? $student->full_name : (string) __('Student');
        $studentCode = $student !== null ? $student->student_code : '';
        $classTitle = $schoolClass !== null ? $schoolClass->title : (string) __('Scheduled Class');
        $sessionDate = $session?->date?->format('Y-m-d') ?? now()->format('Y-m-d');

        return [
            'type' => 'absence_alert',
            'attendance_record_id' => $this->attendanceRecord->id,
            'session_id' => $this->attendanceRecord->session_id,
            'student_id' => $this->attendanceRecord->student_id,
            'student_name' => $studentName,
            'student_code' => $studentCode,
            'class_id' => $schoolClass?->id,
            'class_title' => $classTitle,
            'date' => $sessionDate,
            'message' => __(':student (:code) was marked absent for :class on :date.', [
                'student' => $studentName,
                'code' => $studentCode,
                'class' => $classTitle,
                'date' => $sessionDate,
            ]),
        ];
    }
}
