<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Assignment;
use App\Models\AssignmentDeadlineReminder;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

class SendAssignmentDeadlineRemindersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public int $hoursAhead = 24,
    ) {
        $this->onQueue((string) config('portal.queues.notifications', 'default'));
        $this->afterCommit();
    }

    /**
     * @return array{assignments_scanned: int, reminders_sent: int}
     */
    public function handle(?NotificationService $notificationService = null): array
    {
        $service = $notificationService ?? app(NotificationService::class);
        $now = now();
        $targetDeadline = now()->addHours($this->hoursAhead);

        $assignments = Assignment::withoutGlobalScope(InstitutionScope::class)
            ->where('status', AssignmentStatus::Published->value)
            ->whereNotNull('deadline')
            ->with([
                'schoolClass',
                'extensions',
            ])
            ->get();

        $assignmentsScanned = 0;
        $remindersSent = 0;

        foreach ($assignments as $assignment) {
            $assignmentsScanned++;
            $schoolClass = $assignment->schoolClass;
            if ($schoolClass === null) {
                continue;
            }

            /** @var Collection<int, Student> $students */
            $students = $schoolClass->students()
                ->withoutGlobalScope(InstitutionScope::class)
                ->wherePivot('status', EnrollmentStatus::Active->value)
                ->with([
                    'user' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                    'guardians.user' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                ])
                ->get();

            foreach ($students as $student) {
                if ($student->isSuspended() || $student->hasLeft()) {
                    continue;
                }

                $effectiveDeadline = $assignment->effectiveDeadlineForStudent($student->id);
                if ($effectiveDeadline->lte($now) || $effectiveDeadline->gt($targetDeadline)) {
                    continue;
                }

                $status = $assignment->statusForStudent($student->id);
                if (in_array($status, [
                    AssignmentSubmissionStatus::Submitted,
                    AssignmentSubmissionStatus::Late,
                    AssignmentSubmissionStatus::Graded,
                ], true)) {
                    continue;
                }

                /** @var Collection<int, User> $recipients */
                $recipients = collect();
                if ($student->user !== null && ! $student->user->isSuspended() && ! $student->user->isDeactivated()) {
                    $recipients->push($student->user);
                }
                foreach ($student->guardians as $guardian) {
                    $gUser = $guardian->user;
                    if ($gUser !== null && ! $gUser->isSuspended() && ! $gUser->isDeactivated()) {
                        $recipients->push($gUser);
                    }
                }

                foreach ($recipients->unique('id') as $recipient) {
                    $alreadySent = AssignmentDeadlineReminder::withoutGlobalScope(InstitutionScope::class)
                        ->where('assignment_id', $assignment->id)
                        ->where('student_id', $student->id)
                        ->where('user_id', $recipient->id)
                        ->exists();

                    if ($alreadySent) {
                        continue;
                    }

                    $service->send(
                        user: $recipient,
                        eventType: 'deadline_reminder',
                        title: __('⏰ Assignment Deadline Approaching: :title', ['title' => $assignment->title]),
                        message: __('":title" for :class (:student) is due on :date.', [
                            'title' => $assignment->title,
                            'class' => $schoolClass->title,
                            'student' => $student->full_name,
                            'date' => $effectiveDeadline->format('l, M j, Y • g:i A'),
                        ]),
                        data: [
                            'institution_id' => $assignment->institution_id,
                            'assignment_id' => $assignment->id,
                            'student_id' => $student->id,
                            'deadline' => $effectiveDeadline->toIso8601String(),
                        ],
                        url: route('assignments.show', ['assignment' => $assignment->id]),
                    );

                    AssignmentDeadlineReminder::create([
                        'institution_id' => $assignment->institution_id,
                        'assignment_id' => $assignment->id,
                        'student_id' => $student->id,
                        'user_id' => $recipient->id,
                        'reminded_at' => now(),
                    ]);

                    $remindersSent++;
                }
            }
        }

        return [
            'assignments_scanned' => $assignmentsScanned,
            'reminders_sent' => $remindersSent,
        ];
    }
}
