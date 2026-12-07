<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\ActivitySubmission;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AuthorizedPickup;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\ChildRegistration;
use App\Models\Discount;
use App\Models\EmergencyContact;
use App\Models\Enrollment;
use App\Models\FileAsset;
use App\Models\FreeCard;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\NotificationPreference;
use App\Models\ParentProfile;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\PushSubscription;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\StudentStatusLog;
use App\Models\StudentToken;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

class DataPrivacyService
{
    /**
     * Authorize exporting a student's personal data package (§14, T-16.5).
     *
     * @throws AuthorizationException
     */
    public function authorizeStudentExport(User $actor, Student $student): void
    {
        if (! $actor->hasRole(RoleName::SuperAdmin->value) && (int) $actor->institution_id !== (int) $student->institution_id) {
            throw new AuthorizationException(__('You are not authorized to export data for another institution.'));
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return;
        }

        if ($actor->hasRole(RoleName::Parent->value) && $student->isGuardian($actor)) {
            return;
        }

        if ($actor->hasRole(RoleName::Student->value) && (int) $student->user_id === (int) $actor->id) {
            return;
        }

        throw new AuthorizationException(__('You do not have permission to export this student data.'));
    }

    /**
     * Authorize exporting a guardian/parent user's personal data package (§14, T-16.5).
     *
     * @throws AuthorizationException
     */
    public function authorizeGuardianExport(User $actor, User $targetUser): void
    {
        if (! $actor->hasRole(RoleName::SuperAdmin->value) && (int) $actor->institution_id !== (int) $targetUser->institution_id) {
            throw new AuthorizationException(__('You are not authorized to export data for another institution.'));
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return;
        }

        $isGuardianAccount = $targetUser->hasRole(RoleName::Parent->value)
            || Guardian::withoutGlobalScope(InstitutionScope::class)->where('user_id', $targetUser->id)->exists()
            || ParentProfile::withoutGlobalScope(InstitutionScope::class)->where('user_id', $targetUser->id)->exists();

        if ((int) $actor->id === (int) $targetUser->id && $isGuardianAccount) {
            return;
        }

        throw new AuthorizationException(__('You do not have permission to export this guardian data.'));
    }

    /**
     * Authorize delete or anonymize operations for a student or guardian (§14, T-16.5).
     *
     * @throws AuthorizationException
     */
    public function authorizeErasure(User $actor, int $targetInstitutionId, ?User $targetUser = null): void
    {
        if (! $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            throw new AuthorizationException(__('Only institution administrators can anonymize or delete personal records.'));
        }

        if (! $actor->hasRole(RoleName::SuperAdmin->value) && (int) $actor->institution_id !== $targetInstitutionId) {
            throw new AuthorizationException(__('You cannot modify personal records belonging to another institution.'));
        }

        if ($targetUser !== null) {
            if ((int) $actor->id === (int) $targetUser->id) {
                throw new AuthorizationException(__('You cannot anonymize or delete your own administrator account.'));
            }

            if ($targetUser->hasRole(RoleName::SuperAdmin->value) && ! $actor->hasRole(RoleName::SuperAdmin->value)) {
                throw new AuthorizationException(__('Only a Super Admin can modify another Super Admin account.'));
            }
        }
    }

    /**
     * Collect all structured personal, academic, safety, and financial records for a student.
     *
     * @return array<string, mixed>
     */
    public function exportStudentData(User $actor, Student $student): array
    {
        $this->authorizeStudentExport($actor, $student);

        $student->load([
            'institution',
            'user',
            'guardians.user',
            'emergencyContacts',
            'authorizedPickups',
            'enrollments.schoolClass',
            'attendanceRecords.session.schoolClass',
            'payments.schoolClass',
            'payments.receipt',
            'freeCards.schoolClass',
            'discounts.schoolClass',
            'activitySubmissions.activity',
            'assignmentSubmissions.assignment',
            'quizAttempts.quiz',
            'printRecords.material',
            'statusLogs',
        ]);

        $chatThreads = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->where('student_id', $student->id)
            ->with(['schoolClass', 'teacher', 'guardian', 'messages.sender'])
            ->get();

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'subject_type' => 'student',
            'institution' => [
                'id' => $student->institution_id,
                'name' => $student->institution?->name,
            ],
            'student' => [
                'id' => $student->id,
                'student_code' => $student->student_code,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => $student->full_name,
                'dob' => $student->dob->toDateString(),
                'gender' => $student->gender,
                'kind' => $student->kind instanceof \BackedEnum ? $student->kind->value : (string) $student->kind,
                'status' => $student->resolvedStatus()->value,
                'registered_at' => $student->registered_at?->toIso8601String(),
                'medical_notes' => $student->medical_notes,
                'allergies' => $student->allergies,
                'blood_group' => $student->blood_group,
                'emergency_notes' => $student->emergency_notes,
                'linked_user' => $student->user !== null ? [
                    'id' => $student->user->id,
                    'name' => $student->user->name,
                    'email' => $student->user->email,
                    'phone' => $student->user->phone,
                    'locale' => $student->user->locale,
                    'status' => $student->user->status,
                ] : null,
            ],
            'guardians' => $student->guardians->map(static fn (Guardian $guardian): array => [
                'guardian_id' => $guardian->id,
                'name' => $guardian->user !== null ? $guardian->user->name : $guardian->name,
                'email' => $guardian->user?->email,
                'phone' => $guardian->user?->phone,
                'relationship' => $guardian->pivot?->getAttribute('relationship') ?? $guardian->relationship,
                'is_primary' => (bool) ($guardian->pivot?->getAttribute('is_primary') ?? false),
                'address' => $guardian->address,
            ])->values()->all(),
            'emergency_contacts' => $student->emergencyContacts->map(static fn (EmergencyContact $contact): array => [
                'name' => $contact->name,
                'relationship' => $contact->relationship,
                'phone_primary' => $contact->phone_primary,
                'phone_secondary' => $contact->phone_secondary,
                'priority' => $contact->priority,
                'notes' => $contact->notes,
            ])->values()->all(),
            'authorized_pickups' => $student->authorizedPickups->map(static fn (AuthorizedPickup $pickup): array => [
                'name' => $pickup->name,
                'relationship' => $pickup->relationship,
                'phone' => $pickup->phone,
                'is_active' => $pickup->is_active,
                'notes' => $pickup->notes,
            ])->values()->all(),
            'enrollments' => $student->enrollments->map(static fn (Enrollment $enrollment): array => [
                'class_title' => $enrollment->schoolClass?->title,
                'subject' => $enrollment->schoolClass?->subject,
                'status' => $enrollment->status instanceof \BackedEnum ? $enrollment->status->value : (string) $enrollment->status,
                'source' => $enrollment->source,
                'enrolled_at' => $enrollment->enrolled_at->toIso8601String(),
                'dropped_at' => $enrollment->dropped_at?->toIso8601String(),
            ])->values()->all(),
            'attendance_records' => $student->attendanceRecords->map(static fn (AttendanceRecord $record): array => [
                'class_title' => $record->session?->schoolClass?->title,
                'session_date' => $record->session?->date?->toDateString(),
                'status' => $record->status->value,
                'method' => $record->method->value,
                'scanned_at' => $record->scanned_at?->toIso8601String(),
                'manual_reason' => $record->manual_reason,
            ])->values()->all(),
            'payments' => $student->payments->map(static fn (Payment $payment): array => [
                'id' => $payment->id,
                'class_title' => $payment->schoolClass?->title,
                'month' => $payment->month->toDateString(),
                'amount' => (string) $payment->amount,
                'status' => $payment->status->value,
                'reference_no' => $payment->reference_no,
                'receipt_number' => $payment->receipt?->number,
                'submitted_at' => $payment->submitted_at?->toIso8601String(),
                'reviewed_at' => $payment->reviewed_at?->toIso8601String(),
            ])->values()->all(),
            'free_cards' => $student->freeCards->map(static fn (FreeCard $card): array => [
                'type' => $card->type->value,
                'class_title' => $card->schoolClass?->title,
                'starts_on' => $card->starts_on->toDateString(),
                'ends_on' => $card->expires_on?->toDateString(),
                'status' => $card->status->value,
            ])->values()->all(),
            'discounts' => $student->discounts->map(static fn (Discount $discount): array => [
                'type' => $discount->type->value,
                'category' => $discount->category->value,
                'class_title' => $discount->schoolClass?->title,
                'value' => (string) $discount->value,
                'starts_on' => $discount->starts_on->toDateString(),
                'ends_on' => $discount->ends_on?->toDateString(),
            ])->values()->all(),
            'submissions' => [
                'activities' => $student->activitySubmissions->map(static fn (ActivitySubmission $sub): array => [
                    'activity_title' => $sub->activity?->title,
                    'status' => $sub->status->value,
                    'submitted_at' => $sub->submitted_at->toIso8601String(),
                ])->values()->all(),
                'assignments' => $student->assignmentSubmissions->map(static fn (AssignmentSubmission $sub): array => [
                    'assignment_title' => $sub->assignment?->title,
                    'status' => $sub->status->value,
                    'marks_obtained' => $sub->marks,
                    'submitted_at' => $sub->submitted_at->toIso8601String(),
                ])->values()->all(),
                'quizzes' => $student->quizAttempts->map(static fn (QuizAttempt $attempt): array => [
                    'quiz_title' => $attempt->quiz?->title,
                    'status' => $attempt->status->value,
                    'score' => $attempt->score,
                    'percentage' => $attempt->percentage,
                    'started_at' => $attempt->started_at->toIso8601String(),
                    'completed_at' => $attempt->completed_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'print_records' => $student->printRecords->map(static fn (PrintRecord $record): array => [
                'material_title' => $record->material?->title,
                'month' => $record->month->toDateString(),
                'copies' => $record->copies,
                'printed_at' => $record->printed_at->toIso8601String(),
            ])->values()->all(),
            'chat_threads' => $chatThreads->map(static fn (ChatThread $thread): array => [
                'thread_key' => $thread->thread_key,
                'class_title' => $thread->schoolClass?->title,
                'teacher_name' => $thread->teacher?->name,
                'status' => $thread->status->value,
                'messages' => $thread->messages->map(static fn (ChatMessage $msg): array => [
                    'sender_name' => $msg->sender?->name,
                    'body' => $msg->body,
                    'sent_at' => $msg->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all(),
            'status_logs' => $student->statusLogs->map(static fn (StudentStatusLog $log): array => [
                'from_status' => $log->from_status?->value,
                'to_status' => $log->to_status->value,
                'reason' => $log->reason,
                'changed_at' => $log->changed_at->toIso8601String(),
            ])->values()->all(),
        ];

        audit(
            'privacy.student_exported',
            "Exported personal data archive for student {$student->student_code}",
            $student,
            [
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'student_code' => $student->student_code,
            ],
            $actor
        );

        return $payload;
    }

    /**
     * Collect all personal, linked-family, payment, chat, and preference records for a guardian.
     *
     * @return array<string, mixed>
     */
    public function exportGuardianData(User $actor, User $targetUser): array
    {
        $this->authorizeGuardianExport($actor, $targetUser);

        $targetUser->load(['institution', 'parentProfile.children', 'notificationPreferences', 'pushSubscriptions']);

        $guardianRecords = Guardian::withoutGlobalScope(InstitutionScope::class)
            ->where('user_id', $targetUser->id)
            ->with(['students.enrollments.schoolClass', 'students.payments.schoolClass'])
            ->get();

        $submittedPayments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('submitted_by', $targetUser->id)
            ->with(['student', 'schoolClass', 'receipt'])
            ->orderByDesc('submitted_at')
            ->get();

        $chatThreads = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->where('guardian_user_id', $targetUser->id)
            ->with(['schoolClass', 'student', 'teacher', 'messages.sender'])
            ->get();

        $notifications = $targetUser->notifications()
            ->latest('created_at')
            ->limit(250)
            ->get()
            ->map(static fn ($notif): array => [
                'type' => $notif->type,
                'data' => $notif->data,
                'read_at' => $notif->read_at?->toIso8601String(),
                'created_at' => $notif->created_at?->toIso8601String(),
            ])->values()->all();

        $guardianInstitution = $targetUser->institution_id !== null
            ? Institution::query()->find($targetUser->institution_id)
            : null;

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'subject_type' => 'guardian',
            'institution' => [
                'id' => $targetUser->institution_id,
                'name' => $guardianInstitution?->name,
            ],
            'account' => [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'phone' => $targetUser->phone,
                'locale' => $targetUser->locale,
                'status' => $targetUser->status,
                'created_at' => $targetUser->created_at?->toIso8601String(),
                'last_login_at' => $targetUser->last_login_at !== null
                    ? (string) $targetUser->last_login_at
                    : null,
            ],
            'parent_profile' => $targetUser->parentProfile !== null ? [
                'relationship' => $targetUser->parentProfile->relationship,
                'secondary_phone' => $targetUser->parentProfile->secondary_phone,
                'emergency_contact_name' => $targetUser->parentProfile->emergency_contact_name,
                'emergency_contact_phone' => $targetUser->parentProfile->emergency_contact_phone,
                'consent_terms' => $targetUser->parentProfile->consent_terms,
                'consent_child_safety' => $targetUser->parentProfile->consent_child_safety,
                'consent_photo' => $targetUser->parentProfile->consent_photo,
                'consented_at' => $targetUser->parentProfile->consented_at?->toIso8601String(),
                'child_registrations' => $targetUser->parentProfile->children->map(static fn (ChildRegistration $child): array => [
                    'first_name' => $child->first_name,
                    'last_name' => $child->last_name,
                    'dob' => $child->dob->toDateString(),
                    'nursery_group' => $child->nursery_group,
                ])->values()->all(),
            ] : null,
            'guardian_links' => $guardianRecords->map(static fn (Guardian $guardian): array => [
                'guardian_id' => $guardian->id,
                'relationship' => $guardian->relationship,
                'address' => $guardian->address,
                'children' => $guardian->students->map(static fn (Student $student): array => [
                    'student_id' => $student->id,
                    'student_code' => $student->student_code,
                    'full_name' => $student->full_name,
                    'status' => $student->resolvedStatus()->value,
                ])->values()->all(),
            ])->values()->all(),
            'submitted_payments' => $submittedPayments->map(static fn (Payment $payment): array => [
                'id' => $payment->id,
                'student_code' => $payment->student?->student_code,
                'class_title' => $payment->schoolClass?->title,
                'month' => $payment->month->toDateString(),
                'amount' => (string) $payment->amount,
                'status' => $payment->status->value,
                'receipt_number' => $payment->receipt?->number,
                'submitted_at' => $payment->submitted_at?->toIso8601String(),
            ])->values()->all(),
            'chat_threads' => $chatThreads->map(static fn (ChatThread $thread): array => [
                'thread_key' => $thread->thread_key,
                'class_title' => $thread->schoolClass?->title,
                'student_name' => $thread->student?->full_name,
                'teacher_name' => $thread->teacher?->name,
                'messages' => $thread->messages->map(static fn (ChatMessage $msg): array => [
                    'sender_name' => $msg->sender?->name,
                    'body' => $msg->body,
                    'sent_at' => $msg->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all(),
            'notifications' => $notifications,
            'notification_preferences' => $targetUser->notificationPreferences->map(static fn (NotificationPreference $pref): array => [
                'event_type' => $pref->event_type,
                'channel' => $pref->channel,
                'is_enabled' => $pref->is_enabled,
            ])->values()->all(),
            'push_subscriptions_count' => $targetUser->pushSubscriptions->count(),
        ];

        audit(
            'privacy.guardian_exported',
            "Exported personal data archive for guardian {$targetUser->email}",
            $targetUser,
            [
                'institution_id' => $targetUser->institution_id,
                'target_user_id' => $targetUser->id,
            ],
            $actor
        );

        return $payload;
    }

    /**
     * Build a temporary ZIP archive containing structured JSON + CSV files for a student export.
     */
    public function buildStudentExportZip(User $actor, Student $student): string
    {
        $payload = $this->exportStudentData($actor, $student);
        /** @var list<array<string, mixed>> $enrollments */
        $enrollments = is_array($payload['enrollments'] ?? null) ? $payload['enrollments'] : [];
        /** @var list<array<string, mixed>> $attendance */
        $attendance = is_array($payload['attendance_records'] ?? null) ? $payload['attendance_records'] : [];
        /** @var list<array<string, mixed>> $payments */
        $payments = is_array($payload['payments'] ?? null) ? $payload['payments'] : [];

        $csvSheets = [
            'enrollments.csv' => [
                ['Class', 'Subject', 'Status', 'Source', 'Enrolled At'],
                array_map(static fn (array $row): array => [
                    $row['class_title'] ?? null,
                    $row['subject'] ?? null,
                    $row['status'] ?? null,
                    $row['source'] ?? null,
                    $row['enrolled_at'] ?? null,
                ], $enrollments),
            ],
            'attendance.csv' => [
                ['Class', 'Session Date', 'Status', 'Method', 'Scanned At'],
                array_map(static fn (array $row): array => [
                    $row['class_title'] ?? null,
                    $row['session_date'] ?? null,
                    $row['status'] ?? null,
                    $row['method'] ?? null,
                    $row['scanned_at'] ?? null,
                ], $attendance),
            ],
            'payments.csv' => [
                ['Payment ID', 'Class', 'Month', 'Amount', 'Status', 'Receipt Number', 'Submitted At'],
                array_map(static fn (array $row): array => [
                    $row['id'] ?? null,
                    $row['class_title'] ?? null,
                    $row['month'] ?? null,
                    $row['amount'] ?? null,
                    $row['status'] ?? null,
                    $row['receipt_number'] ?? null,
                    $row['submitted_at'] ?? null,
                ], $payments),
            ],
        ];

        return $this->writeZipPackage("student-{$student->student_code}", $payload, $csvSheets);
    }

    /**
     * Build a temporary ZIP archive containing structured JSON + CSV files for a guardian export.
     */
    public function buildGuardianExportZip(User $actor, User $targetUser): string
    {
        $payload = $this->exportGuardianData($actor, $targetUser);
        /** @var list<array<string, mixed>> $submittedPayments */
        $submittedPayments = is_array($payload['submitted_payments'] ?? null) ? $payload['submitted_payments'] : [];

        $csvSheets = [
            'payments.csv' => [
                ['Payment ID', 'Student Code', 'Class', 'Month', 'Amount', 'Status', 'Receipt Number', 'Submitted At'],
                array_map(static fn (array $row): array => [
                    $row['id'] ?? null,
                    $row['student_code'] ?? null,
                    $row['class_title'] ?? null,
                    $row['month'] ?? null,
                    $row['amount'] ?? null,
                    $row['status'] ?? null,
                    $row['receipt_number'] ?? null,
                    $row['submitted_at'] ?? null,
                ], $submittedPayments),
            ],
        ];

        return $this->writeZipPackage("guardian-{$targetUser->id}", $payload, $csvSheets);
    }

    /**
     * Anonymize or delete a student record and purge PII while retaining ledger/audit integrity (§14, T-16.5).
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function anonymizeOrDeleteStudent(User $actor, Student $student, string $mode, ?string $reason = null): Student
    {
        if (! in_array($mode, ['anonymize', 'delete'], true)) {
            throw new InvalidArgumentException(__('Invalid erasure mode specified.'));
        }

        $linkedUser = $student->user_id !== null
            ? User::query()->find($student->user_id)
            : null;

        $this->authorizeErasure($actor, (int) $student->institution_id, $linkedUser);

        $cleanReason = trim((string) ($reason ?? ''));
        $auditReason = $cleanReason !== '' ? $cleanReason : __('Data protection erasure request (§14)');

        return DB::transaction(function () use ($actor, $student, $linkedUser, $mode, $auditReason): Student {
            $institutionId = (int) $student->institution_id;
            $previousStatus = $student->resolvedStatus()->value;

            // 1. Delete student photo file if stored privately
            $photoAsset = $student->photo;
            $student->update([
                'first_name' => 'Anonymized',
                'last_name' => "Student #{$student->id}",
                'dob' => '1900-01-01',
                'gender' => null,
                'photo_file_id' => null,
                'status' => StudentStatus::Left->value,
                'status_reason' => $auditReason,
                'status_changed_at' => now(),
                'status_changed_by' => $actor->id,
                'left_at' => $student->left_at ?? now(),
                'medical_notes' => null,
                'allergies' => null,
                'blood_group' => null,
                'emergency_notes' => null,
            ]);

            if ($photoAsset instanceof FileAsset) {
                $this->purgeFileAsset($photoAsset);
            }

            // 2. Purge child-safety contacts and authorized pickup PII + photos
            EmergencyContact::withoutGlobalScope(InstitutionScope::class)
                ->where('student_id', $student->id)
                ->delete();

            $pickups = AuthorizedPickup::withoutGlobalScope(InstitutionScope::class)
                ->where('student_id', $student->id)
                ->with('photo')
                ->get();

            foreach ($pickups as $pickup) {
                $pickupPhoto = $pickup->photo;
                $pickup->delete();
                if ($pickupPhoto instanceof FileAsset) {
                    $this->purgeFileAsset($pickupPhoto);
                }
            }

            // 3. Revoke every QR card token immediately and erase encrypted QR secrets
            StudentToken::withoutGlobalScope(InstitutionScope::class)
                ->where('student_id', $student->id)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                    'revoked_by' => $actor->id,
                    'revocation_reason' => 'Data anonymization / erasure (§14)',
                    'token_encrypted' => null,
                    'qr_svg' => null,
                ]);

            // 4. Close active enrollments & detach guardian links
            Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('student_id', $student->id)
                ->where('status', '!=', EnrollmentStatus::Dropped->value)
                ->update([
                    'status' => EnrollmentStatus::Dropped->value,
                    'dropped_at' => now(),
                    'notes' => 'Dropped on data privacy erasure',
                ]);

            $student->guardians()->detach();

            // 5. Soft-delete unflagged chat content while preserving flagged moderation evidence (§14)
            $this->softDeleteUnflaggedStudentChats($student->id);

            // 6. Anonymize linked student login account if any
            if ($linkedUser !== null) {
                $this->scrubAndDeactivateUserAccount($linkedUser, 'student');
            }

            // 7. Record lifecycle status log
            StudentStatusLog::create([
                'institution_id' => $institutionId,
                'student_id' => $student->id,
                'from_status' => $previousStatus,
                'to_status' => StudentStatus::Left->value,
                'reason' => $auditReason,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);

            if ($mode === 'delete') {
                $student->delete();
            }

            audit(
                $mode === 'delete' ? 'privacy.student_deleted' : 'privacy.student_anonymized',
                $mode === 'delete'
                    ? "Deleted and purged PII for student {$student->student_code}"
                    : "Anonymized PII for student {$student->student_code}",
                $student,
                [
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'student_code' => $student->student_code,
                    'mode' => $mode,
                    'reason' => $auditReason,
                ],
                $actor
            );

            return $student->fresh() ?? $student;
        });
    }

    /**
     * Anonymize or delete a guardian user profile while preserving financial/audit integrity (§14, T-16.5).
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function anonymizeOrDeleteGuardian(User $actor, User $targetUser, string $mode, ?string $reason = null): User
    {
        if (! in_array($mode, ['anonymize', 'delete'], true)) {
            throw new InvalidArgumentException(__('Invalid erasure mode specified.'));
        }

        $institutionId = (int) ($targetUser->institution_id ?? current_institution_id() ?? 1);
        $this->authorizeErasure($actor, $institutionId, $targetUser);

        $cleanReason = trim((string) ($reason ?? ''));
        $auditReason = $cleanReason !== '' ? $cleanReason : __('Guardian data protection erasure request (§14)');

        return DB::transaction(function () use ($actor, $targetUser, $institutionId, $mode, $auditReason): User {
            $guardianRows = Guardian::withoutGlobalScope(InstitutionScope::class)
                ->where('user_id', $targetUser->id)
                ->get();

            foreach ($guardianRows as $guardian) {
                if ($mode === 'delete') {
                    $guardian->students()->detach();
                    $guardian->delete();
                } else {
                    $guardian->update([
                        'address' => null,
                    ]);
                }
            }

            $parentProfile = ParentProfile::withoutGlobalScope(InstitutionScope::class)
                ->where('user_id', $targetUser->id)
                ->first();

            if ($parentProfile !== null) {
                $childRegistrations = ChildRegistration::withoutGlobalScope(InstitutionScope::class)
                    ->where('parent_profile_id', $parentProfile->id)
                    ->get();

                foreach ($childRegistrations as $childReg) {
                    if ($mode === 'delete') {
                        $childReg->delete();
                    } else {
                        $childReg->update([
                            'first_name' => 'Anonymized',
                            'last_name' => "Child #{$childReg->id}",
                            'dob' => '1900-01-01',
                            'gender' => null,
                            'medical_notes' => null,
                            'dietary_needs' => null,
                            'special_notes' => null,
                        ]);
                    }
                }

                if ($mode === 'delete') {
                    $parentProfile->delete();
                } else {
                    $parentProfile->update([
                        'secondary_phone' => null,
                        'emergency_contact_name' => null,
                        'emergency_contact_phone' => null,
                        'consent_ip' => null,
                        'phone_verification_code' => null,
                        'phone_verification_expires_at' => null,
                    ]);
                }
            }

            // Soft-delete unflagged guardian chat content while preserving flagged safety evidence
            $this->softDeleteUnflaggedGuardianChats($targetUser->id);

            // Scrub PII and deactivate guardian User account cleanly without breaking ledger FKs
            $this->scrubAndDeactivateUserAccount($targetUser, 'guardian');

            audit(
                $mode === 'delete' ? 'privacy.guardian_deleted' : 'privacy.guardian_anonymized',
                $mode === 'delete'
                    ? "Deleted guardian profile and purged PII for user #{$targetUser->id}"
                    : "Anonymized PII for guardian user #{$targetUser->id}",
                $targetUser,
                [
                    'institution_id' => $institutionId,
                    'target_user_id' => $targetUser->id,
                    'mode' => $mode,
                    'reason' => $auditReason,
                ],
                $actor
            );

            return $targetUser->fresh() ?? $targetUser;
        });
    }

    private function scrubAndDeactivateUserAccount(User $user, string $roleLabel): void
    {
        $suffix = Str::lower(Str::random(6));
        $label = ucfirst($roleLabel);

        $user->forceFill([
            'name' => "Anonymized {$label} #{$user->id}",
            'email' => "anonymized-{$roleLabel}-{$user->id}-{$suffix}@anonymized.local",
            'phone' => null,
            'password' => Hash::make(Str::random(40)),
            'status' => 'deactivated',
            'remember_token' => null,
            'email_verified_at' => null,
            'phone_verified_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        PushSubscription::withoutGlobalScope(InstitutionScope::class)
            ->where('user_id', $user->id)
            ->delete();

        NotificationPreference::where('user_id', $user->id)->delete();
        $user->notifications()->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    private function softDeleteUnflaggedStudentChats(int $studentId): void
    {
        $threadIds = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->where('student_id', $studentId)
            ->pluck('id');

        if ($threadIds->isEmpty()) {
            return;
        }

        ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->whereIn('thread_id', $threadIds)
            ->whereNull('flagged_at')
            ->delete();

        $flaggedThreadIds = ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->whereIn('thread_id', $threadIds)
            ->whereNotNull('flagged_at')
            ->distinct()
            ->pluck('thread_id')
            ->all();

        $deletableThreads = $threadIds->diff($flaggedThreadIds)->all();
        if ($deletableThreads !== []) {
            ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->whereIn('id', $deletableThreads)
                ->delete();
        }
    }

    private function softDeleteUnflaggedGuardianChats(int $guardianUserId): void
    {
        $threadIds = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->where('guardian_user_id', $guardianUserId)
            ->pluck('id');

        if ($threadIds->isEmpty()) {
            return;
        }

        ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->whereIn('thread_id', $threadIds)
            ->where('sender_id', $guardianUserId)
            ->whereNull('flagged_at')
            ->delete();

        $flaggedThreadIds = ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->whereIn('thread_id', $threadIds)
            ->whereNotNull('flagged_at')
            ->distinct()
            ->pluck('thread_id')
            ->all();

        $deletableThreads = $threadIds->diff($flaggedThreadIds)->all();
        if ($deletableThreads !== []) {
            ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->whereIn('id', $deletableThreads)
                ->delete();
        }
    }

    private function purgeFileAsset(FileAsset $asset): void
    {
        try {
            if ($asset->disk && $asset->path && Storage::disk($asset->disk)->exists($asset->path)) {
                Storage::disk($asset->disk)->delete($asset->path);
            }
        } catch (\Throwable) {
            // Best-effort physical cleanup during DB erasure
        }

        $asset->delete();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, array{0: list<string>, 1: list<list<mixed>>}>  $csvSheets
     */
    private function writeZipPackage(string $prefix, array $payload, array $csvSheets): string
    {
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        $safePrefix = preg_replace('/[^A-Za-z0-9\-_]+/', '-', $prefix) ?: 'export';
        $zipPath = $tmpDir.DIRECTORY_SEPARATOR.$safePrefix.'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.zip';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__('Unable to create temporary export archive.'));
        }

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}';
        $zip->addFromString('data-export.json', $json);

        foreach ($csvSheets as $filename => [$headers, $rows]) {
            $zip->addFromString($filename, $this->renderSafeCsv($headers, $rows));
        }

        $zip->close();

        return $zipPath;
    }

    /**
     * Render RFC 4180 CSV with OWASP spreadsheet formula-injection protection.
     *
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    private function renderSafeCsv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            $sanitized = array_map(static function (mixed $cell): string {
                $str = $cell === null ? '' : (string) $cell;
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    return "'".$str;
                }

                return $str;
            }, $row);
            fputcsv($handle, $sanitized);
        }

        rewind($handle);
        $content = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $content;
    }
}
