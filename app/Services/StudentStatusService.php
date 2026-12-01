<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\Enrollment;
use App\Models\FreeCard;
use App\Models\Student;
use App\Models\StudentStatusLog;
use App\Models\User;
use App\Notifications\StudentStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class StudentStatusService
{
    public function __construct(
        private readonly QrService $qrService
    ) {}

    /**
     * Transition a student through the §5.3 status state machine with mandatory reason and full audit trail.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function transition(
        Student $student,
        StudentStatus $targetStatus,
        string $reason,
        User $actor,
        array $metadata = []
    ): Student {
        $fromStatus = $student->resolvedStatus();

        if (! $fromStatus->canTransitionTo($targetStatus)) {
            throw new InvalidArgumentException(
                __('Cannot transition student from :from to :to according to institutional lifecycle rules (§5.3).', [
                    'from' => $fromStatus->label(),
                    'to' => $targetStatus->label(),
                ])
            );
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException(__('A valid reason is required for changing student status (§5.3).'));
        }

        $now = now();

        DB::transaction(function () use ($student, $fromStatus, $targetStatus, $cleanReason, $actor, $metadata, $now) {
            $updateData = [
                'status' => $targetStatus,
                'status_reason' => $cleanReason,
                'status_changed_at' => $now,
                'status_changed_by' => $actor->id,
            ];

            if ($targetStatus === StudentStatus::Suspended) {
                $updateData['suspended_at'] = $now;
            } elseif ($targetStatus === StudentStatus::Active) {
                $updateData['suspended_at'] = null;
            } elseif ($targetStatus === StudentStatus::Left) {
                $updateData['left_at'] = $now;
            }

            $student->update($updateData);

            // Enforce side effects on enrollments, free cards, and QR tokens (§5.3, §7.3)
            if ($targetStatus === StudentStatus::Left) {
                // Close active and waitlisted enrollments
                Enrollment::where('institution_id', $student->institution_id)
                    ->where('student_id', $student->id)
                    ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Waitlisted->value])
                    ->update([
                        'status' => EnrollmentStatus::Dropped->value,
                        'dropped_at' => $now,
                        'notes' => __('Student left institution: :reason', ['reason' => $cleanReason]),
                    ]);

                // Revoke active free cards
                FreeCard::where('institution_id', $student->institution_id)
                    ->where('student_id', $student->id)
                    ->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
                    ->update([
                        'status' => FreeCardStatus::Revoked->value,
                        'revoked_at' => $now,
                        'revoked_by' => $actor->id,
                        'revocation_reason' => __('Student left institution: :reason', ['reason' => $cleanReason]),
                    ]);

                // Permanently revoke active QR token
                $this->qrService->revokeActiveToken(
                    $student,
                    __('Student marked as Left: :reason', ['reason' => $cleanReason]),
                    $actor
                );
            }

            // Synchronize dedicated student User portal access if the user holds only the Student role
            $studentUser = $student->user;
            if ($studentUser !== null && $this->isDedicatedStudentAccount($studentUser)) {
                if ($targetStatus === StudentStatus::Suspended) {
                    $studentUser->update(['status' => UserStatus::Suspended->value]);
                } elseif ($targetStatus === StudentStatus::Left) {
                    $studentUser->update(['status' => UserStatus::Deactivated->value]);
                } elseif ($targetStatus === StudentStatus::Active) {
                    $studentUser->update(['status' => UserStatus::Active->value]);
                }
            }

            // Write immutable StudentStatusLog audit entry
            StudentStatusLog::create([
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'from_status' => $fromStatus->value,
                'to_status' => $targetStatus->value,
                'reason' => $cleanReason,
                'changed_by' => $actor->id,
                'metadata' => ! empty($metadata) ? $metadata : null,
                'changed_at' => $now,
            ]);
        });

        // Write central Spatie Activitylog audit trail (§14)
        if (function_exists('audit')) {
            audit(
                'student.status_changed',
                "Student {$student->full_name} ({$student->student_code}) status changed from {$fromStatus->value} to {$targetStatus->value}: {$cleanReason}",
                $student,
                [
                    'student_code' => $student->student_code,
                    'from_status' => $fromStatus->value,
                    'to_status' => $targetStatus->value,
                    'reason' => $cleanReason,
                    'metadata' => $metadata,
                ],
                $actor
            );
        }

        // Notify student user and linked guardian users
        $this->notifyStakeholders($student, $fromStatus, $targetStatus, $cleanReason);

        return $student->fresh() ?? $student;
    }

    public function activate(Student $student, string $reason, User $actor): Student
    {
        return $this->transition($student, StudentStatus::Active, $reason, $actor);
    }

    public function suspend(Student $student, string $reason, User $actor): Student
    {
        return $this->transition($student, StudentStatus::Suspended, $reason, $actor);
    }

    public function markLeft(Student $student, string $reason, User $actor): Student
    {
        return $this->transition($student, StudentStatus::Left, $reason, $actor);
    }

    private function isDedicatedStudentAccount(User $user): bool
    {
        if (! $user->hasRole(RoleName::Student->value)) {
            return false;
        }

        // Do not lock out staff/parent multi-role accounts accidentally
        return ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
            RoleName::Parent->value,
            RoleName::Cashier->value,
            RoleName::PrintingStaff->value,
            RoleName::AttendanceMarshal->value,
        ]);
    }

    private function notifyStakeholders(
        Student $student,
        StudentStatus $fromStatus,
        StudentStatus $toStatus,
        string $reason
    ): void {
        $recipients = collect();

        if ($student->user !== null) {
            $recipients->push($student->user);
        }

        $guardianUsers = $student->guardians()
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter();

        $recipients = $recipients->merge($guardianUsers)->unique('id');

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new StudentStatusChangedNotification($student, $fromStatus, $toStatus, $reason));
        }
    }
}
