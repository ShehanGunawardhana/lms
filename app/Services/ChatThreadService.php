<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Events\ChatMessageSent;
use App\Events\ChatThreadRead;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Enrollment;
use App\Models\FileAsset;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChatThreadService
{
    public function isChatEnabled(?int $institutionId = null): bool
    {
        if ($institutionId !== null) {
            $setting = Setting::query()
                ->where('institution_id', $institutionId)
                ->where('key', 'chat.enabled')
                ->first();

            if ($setting !== null) {
                return (bool) $setting->getTypedValue();
            }

            return (bool) config('portal.chat.enabled', true);
        }

        return (bool) portal_setting('chat.enabled', config('portal.chat.enabled', true));
    }

    /**
     * Evaluate whether a 1:1 direct chat pair is strictly permitted in a class (§11, §14).
     *
     * Permitted pairs ONLY:
     *  - Student <-> Lecturer (scoped to InstituteClass where student is actively enrolled & lecturer is teacher)
     *  - Parent  <-> Teacher  (scoped to NurseryGroup or class where linked child is actively enrolled & teacher is assigned)
     *
     * Explicitly forbidden:
     *  - Student <-> Student (ever)
     *  - Parent  <-> Student
     *  - Parent  <-> Parent
     *  - Teacher <-> Teacher
     *  - Any user <-> Unrelated class teacher / non-enrolled student / other family's child
     *  - Support / admin / finance / station roles in 1:1 threads (admins audit via `chat.audit`)
     *  - Cross-institution pairs
     *
     * @return array{
     *     allowed: bool,
     *     reason: string,
     *     message: string,
     *     thread_type: 'student_lecturer'|'parent_teacher'|null,
     *     teacher_user_id: int|null,
     *     student_id: int|null,
     *     guardian_user_id: int|null
     * }
     */
    public function evaluateDirectPair(
        User $initiator,
        User $recipient,
        SchoolClass $schoolClass,
        ?Student $student = null,
    ): array {
        $deny = static fn (string $reason, string $message): array => [
            'allowed' => false,
            'reason' => $reason,
            'message' => $message,
            'thread_type' => null,
            'teacher_user_id' => null,
            'student_id' => null,
            'guardian_user_id' => null,
        ];

        $institutionId = (int) $schoolClass->institution_id;

        if (! $this->isChatEnabled($institutionId)) {
            return $deny('chat_disabled', __('Private chat is currently disabled for this institution.'));
        }

        if ((int) $initiator->id === (int) $recipient->id) {
            return $deny('self_chat_forbidden', __('You cannot open a private chat thread with yourself.'));
        }

        if ($initiator->isSuspended() || $initiator->isDeactivated() || $recipient->isSuspended() || $recipient->isDeactivated()) {
            return $deny('account_inactive', __('Suspended or deactivated accounts cannot participate in chat.'));
        }

        if ((int) $initiator->institution_id !== $institutionId || (int) $recipient->institution_id !== $institutionId) {
            return $deny('cross_institution_forbidden', __('Cross-institution chat is strictly forbidden.'));
        }

        if ($student !== null && (int) $student->institution_id !== $institutionId) {
            return $deny('cross_institution_forbidden', __('Cross-institution student chat is strictly forbidden.'));
        }

        $initiatorIsStudent = $initiator->hasRole(RoleName::Student->value);
        $recipientIsStudent = $recipient->hasRole(RoleName::Student->value);
        $initiatorIsParent = $initiator->hasRole(RoleName::Parent->value);
        $recipientIsParent = $recipient->hasRole(RoleName::Parent->value);
        $initiatorIsTeacher = $initiator->hasRole(RoleName::Teacher->value);
        $recipientIsTeacher = $recipient->hasRole(RoleName::Teacher->value);

        // Child-safety hard blocks (§11, §14)
        if ($initiatorIsStudent && $recipientIsStudent) {
            return $deny('student_to_student_forbidden', __('Students cannot chat with other students.'));
        }

        if (($initiatorIsParent && $recipientIsStudent) || ($initiatorIsStudent && $recipientIsParent)) {
            return $deny('parent_to_student_forbidden', __('Direct student-to-parent chat threads are not permitted.'));
        }

        if ($initiatorIsParent && $recipientIsParent) {
            return $deny('parent_to_parent_forbidden', __('Parent-to-parent chat threads are not permitted.'));
        }

        if ($initiatorIsTeacher && $recipientIsTeacher) {
            return $deny('teacher_to_teacher_forbidden', __('Private class chat only connects students/parents with their class teacher.'));
        }

        // Reject any disallowed staff/admin roles (e.g. Cashier, PrintingStaff, AttendanceMarshal, Admin, SuperAdmin)
        $initiatorHasChatPartyRole = $initiatorIsTeacher || $initiatorIsStudent || $initiatorIsParent;
        $recipientHasChatPartyRole = $recipientIsTeacher || $recipientIsStudent || $recipientIsParent;

        if (! $initiatorHasChatPartyRole || ! $recipientHasChatPartyRole) {
            return $deny('role_not_permitted', __('Only class lecturers/teachers, enrolled students, and linked parents may open 1:1 class chat threads.'));
        }

        // One side must be the class teacher and the other side must be Student or Parent
        if (! $initiatorIsTeacher && ! $recipientIsTeacher) {
            return $deny('role_not_permitted', __('One participant must be the assigned class lecturer or teacher.'));
        }

        $teacherUser = $initiatorIsTeacher ? $initiator : $recipient;
        $otherUser = $initiatorIsTeacher ? $recipient : $initiator;

        if ((int) $schoolClass->teacher_id !== (int) $teacherUser->id) {
            return $deny('not_class_lecturer', __('You can only chat with the assigned lecturer or teacher of this class.'));
        }

        // Case A: Student <-> Lecturer (InstituteClass only)
        if ($otherUser->hasRole(RoleName::Student->value)) {
            $classKind = $schoolClass->kind instanceof ClassKind
                ? $schoolClass->kind
                : ClassKind::tryFrom((string) $schoolClass->kind);

            if ($classKind === ClassKind::NurseryGroup) {
                return $deny('nursery_requires_parent_teacher', __('In nursery classes, private chat is strictly between the parent and teacher.'));
            }

            $targetStudent = $student ?? Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('user_id', $otherUser->id)
                ->first();

            if ($targetStudent === null || (int) $targetStudent->user_id !== (int) $otherUser->id) {
                return $deny('student_profile_mismatch', __('Student user profile does not match the selected student record.'));
            }

            if ($targetStudent->isSuspended() || $targetStudent->hasLeft()) {
                return $deny('student_inactive', __('Suspended or withdrawn students cannot participate in chat.'));
            }

            if (! $this->hasActiveEnrollment($institutionId, $schoolClass->id, $targetStudent->id)) {
                return $deny('not_enrolled', __('Student must have an active enrollment in this class to chat with the lecturer.'));
            }

            return [
                'allowed' => true,
                'reason' => 'ok',
                'message' => __('Student-lecturer chat permitted.'),
                'thread_type' => 'student_lecturer',
                'teacher_user_id' => $teacherUser->id,
                'student_id' => $targetStudent->id,
                'guardian_user_id' => null,
            ];
        }

        // Case B: Parent <-> Teacher
        if ($otherUser->hasRole(RoleName::Parent->value)) {
            $targetStudent = $student ?? $this->resolveEnrolledChildForGuardian($institutionId, $schoolClass->id, $otherUser->id);

            if ($targetStudent === null) {
                return $deny('not_student_guardian', __('Parent must have an actively enrolled child in this class to chat with the teacher.'));
            }

            if (! $targetStudent->isGuardian($otherUser)) {
                return $deny('not_student_guardian', __('You are not registered as a guardian for this student.'));
            }

            if ($targetStudent->isSuspended() || $targetStudent->hasLeft()) {
                return $deny('student_inactive', __('Student record is inactive or withdrawn.'));
            }

            if (! $this->hasActiveEnrollment($institutionId, $schoolClass->id, $targetStudent->id)) {
                return $deny('not_enrolled', __('Child must have an active enrollment in this class to chat with the teacher.'));
            }

            return [
                'allowed' => true,
                'reason' => 'ok',
                'message' => __('Parent-teacher chat permitted.'),
                'thread_type' => 'parent_teacher',
                'teacher_user_id' => $teacherUser->id,
                'student_id' => $targetStudent->id,
                'guardian_user_id' => $otherUser->id,
            ];
        }

        return $deny('role_not_permitted', __('Chat pair is not permitted.'));
    }

    public function canUsersChatInClass(
        User $initiator,
        User $recipient,
        SchoolClass $schoolClass,
        ?Student $student = null,
    ): bool {
        return $this->evaluateDirectPair($initiator, $recipient, $schoolClass, $student)['allowed'];
    }

    /**
     * Open an existing 1:1 thread or create a new one after enforcing all child-safety rules (§11).
     *
     * @throws AuthorizationException
     */
    public function openOrGetThread(
        User $initiator,
        User $recipient,
        SchoolClass $schoolClass,
        ?Student $student = null,
    ): ChatThread {
        $eval = $this->evaluateDirectPair($initiator, $recipient, $schoolClass, $student);

        if (! $eval['allowed'] || $eval['teacher_user_id'] === null || $eval['student_id'] === null) {
            throw new AuthorizationException($eval['message']);
        }

        $institutionId = (int) $schoolClass->institution_id;
        $teacherId = $eval['teacher_user_id'];
        $studentId = $eval['student_id'];
        $guardianUserId = $eval['guardian_user_id'];

        $threadKey = ChatThread::buildThreadKey($institutionId, $schoolClass->id, $studentId, $teacherId, $guardianUserId);

        $createdNow = false;

        /** @var ChatThread $thread */
        $thread = DB::transaction(function () use (
            $institutionId,
            $schoolClass,
            $studentId,
            $teacherId,
            $guardianUserId,
            $threadKey,
            &$createdNow,
        ): ChatThread {
            $existing = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->where('thread_key', $threadKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $createdNow = true;

            return ChatThread::create([
                'institution_id' => $institutionId,
                'class_id' => $schoolClass->id,
                'student_id' => $studentId,
                'teacher_id' => $teacherId,
                'guardian_user_id' => $guardianUserId,
                'thread_key' => $threadKey,
                'status' => ChatThreadStatus::Active,
            ]);
        });

        if ($createdNow) {
            audit(
                'chat.thread.created',
                "Opened 1:1 {$eval['thread_type']} chat thread in class '{$schoolClass->title}'",
                $thread,
                [
                    'class_id' => $schoolClass->id,
                    'student_id' => $studentId,
                    'teacher_id' => $teacherId,
                    'guardian_user_id' => $guardianUserId,
                    'thread_type' => $eval['thread_type'],
                ],
                $initiator,
            );
        }

        return $thread->fresh(['schoolClass', 'student.user', 'teacher', 'guardian']) ?? $thread;
    }

    /**
     * Send a message inside an authorized active thread (§11).
     *
     * @throws AuthorizationException
     */
    public function sendMessage(
        ChatThread $thread,
        User $sender,
        ?string $body = null,
        ?FileAsset $fileAsset = null,
    ): ChatMessage {
        $this->guardParticipantCanSend($thread, $sender);

        $trimmedBody = $body !== null ? trim($body) : null;
        if (($trimmedBody === null || $trimmedBody === '') && $fileAsset === null) {
            throw new InvalidArgumentException(__('A message body or file attachment is required.'));
        }

        if ($fileAsset !== null && (int) $fileAsset->institution_id !== (int) $thread->institution_id) {
            throw new AuthorizationException(__('Attached file belongs to a different institution.'));
        }

        /** @var ChatMessage $message */
        $message = DB::transaction(function () use ($thread, $sender, $trimmedBody, $fileAsset): ChatMessage {
            $created = ChatMessage::create([
                'institution_id' => $thread->institution_id,
                'thread_id' => $thread->id,
                'sender_id' => $sender->id,
                'body' => $trimmedBody !== '' ? $trimmedBody : null,
                'file_id' => $fileAsset?->id,
            ]);

            $thread->update([
                'last_message_at' => now(),
            ]);

            return $created;
        });

        $loaded = $message->fresh(['sender', 'fileAsset']) ?? $message;

        ChatMessageSent::dispatch($loaded);

        return $loaded;
    }

    /**
     * Mark unread incoming messages in the thread as read by the participant.
     *
     * @throws AuthorizationException
     */
    public function markThreadRead(ChatThread $thread, User $reader): int
    {
        if (! $thread->isParticipant($reader)) {
            throw new AuthorizationException(__('You are not a participant in this chat thread.'));
        }

        $updated = ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $thread->institution_id)
            ->where('thread_id', $thread->id)
            ->where('sender_id', '!=', $reader->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($updated > 0) {
            ChatThreadRead::dispatch($thread, $reader->id);
        }

        return $updated;
    }

    /**
     * Close a chat thread cleanly (by assigned teacher or audit-authorized admin).
     *
     * @throws AuthorizationException
     */
    public function closeThread(ChatThread $thread, User $actor): ChatThread
    {
        $sameInstitution = (int) $actor->institution_id === (int) $thread->institution_id;
        $isAssignedTeacher = $sameInstitution && (int) $actor->id === (int) $thread->teacher_id;
        $isAuditor = ($sameInstitution || $actor->hasRole(RoleName::SuperAdmin->value))
            && $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);

        if (! $isAssignedTeacher && ! $isAuditor) {
            throw new AuthorizationException(__('Only the class teacher or an administrator can close this chat thread.'));
        }

        if ($thread->status !== ChatThreadStatus::Closed) {
            $thread->update(['status' => ChatThreadStatus::Closed]);

            audit(
                'chat.thread.closed',
                "Closed chat thread #{$thread->id}",
                $thread,
                ['class_id' => $thread->class_id],
                $actor,
            );
        }

        return $thread->fresh() ?? $thread;
    }

    /**
     * Query only threads the given user participates in within their institution.
     *
     * @return EloquentCollection<int, ChatThread>
     */
    public function getThreadsForUser(User $user): EloquentCollection
    {
        if ($user->isSuspended() || $user->isDeactivated() || $user->institution_id === null) {
            return new EloquentCollection;
        }

        $institutionId = (int) $user->institution_id;
        $studentIds = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('user_id', $user->id)
            ->pluck('id')
            ->all();

        return ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'student', 'teacher', 'guardian', 'latestMessage'])
            ->where('institution_id', $institutionId)
            ->where(function ($q) use ($user, $studentIds): void {
                $q->where('teacher_id', $user->id)
                    ->orWhere('guardian_user_id', $user->id);

                if ($studentIds !== []) {
                    $q->orWhere(function ($sq) use ($studentIds): void {
                        $sq->whereNull('guardian_user_id')
                            ->whereIn('student_id', $studentIds);
                    });
                }
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Return per-thread unread counts for a user's accessible threads in one query.
     *
     * @param  EloquentCollection<int, ChatThread>  $threads
     * @return array<int, int>
     */
    public function getUnreadCountsByThread(EloquentCollection $threads, User $user): array
    {
        if ($threads->isEmpty() || $user->institution_id === null) {
            return [];
        }

        $threadIds = $threads->pluck('id')->all();

        $rows = ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $user->institution_id)
            ->whereIn('thread_id', $threadIds)
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->selectRaw('thread_id, COUNT(*) as unread_total')
            ->groupBy('thread_id')
            ->pluck('unread_total', 'thread_id')
            ->all();

        /** @var array<int, int> $counts */
        $counts = [];
        foreach ($rows as $tId => $cnt) {
            $counts[(int) $tId] = (int) $cnt;
        }

        return $counts;
    }

    /**
     * Count total unread private chat messages for the authenticated user.
     */
    public function getUnreadCountForUser(User $user): int
    {
        $threads = $this->getThreadsForUser($user);
        if ($threads->isEmpty()) {
            return 0;
        }

        return array_sum($this->getUnreadCountsByThread($threads, $user));
    }

    /**
     * Return strictly authorized 1:1 counterparties the user can start or resume a class chat with (§11).
     * Never exposes peer students, peer parents, unrelated teachers, or cross-institution users.
     *
     * @return Collection<int, array{
     *     key: string,
     *     recipient_user_id: int,
     *     recipient_name: string,
     *     role_label: string,
     *     class_id: int,
     *     class_title: string,
     *     student_id: int,
     *     student_name: string
     * }>
     */
    public function getPermittedContactsForUser(User $user): Collection
    {
        if ($user->isSuspended() || $user->isDeactivated() || $user->institution_id === null) {
            return collect();
        }

        $institutionId = (int) $user->institution_id;
        if (! $this->isChatEnabled($institutionId)) {
            return collect();
        }

        /** @var Collection<int, array{key: string, recipient_user_id: int, recipient_name: string, role_label: string, class_id: int, class_title: string, student_id: int, student_name: string}> $contacts */
        $contacts = collect();
        $seen = [];

        $pushUnique = static function (array $item) use (&$contacts, &$seen): void {
            if (isset($seen[$item['key']])) {
                return;
            }
            $seen[$item['key']] = true;
            $contacts->push($item);
        };

        // 1. Student -> Lecturers of active InstituteClass enrollments (never NurseryGroup, never peers)
        if ($user->hasRole(RoleName::Student->value)) {
            $student = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('user_id', $user->id)
                ->first();

            if ($student !== null && ! $student->isSuspended() && ! $student->hasLeft()) {
                $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
                    ->with(['schoolClass.teacher'])
                    ->where('institution_id', $institutionId)
                    ->where('student_id', $student->id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->get();

                foreach ($enrollments as $enrollment) {
                    $schoolClass = $enrollment->schoolClass;
                    $teacher = $schoolClass?->teacher;
                    if ($schoolClass === null || $teacher === null) {
                        continue;
                    }

                    $kind = $schoolClass->kind instanceof ClassKind
                        ? $schoolClass->kind
                        : ClassKind::tryFrom((string) $schoolClass->kind);

                    if ($kind === ClassKind::NurseryGroup || ! $this->canUsersChatInClass($user, $teacher, $schoolClass, $student)) {
                        continue;
                    }

                    $pushUnique([
                        'key' => $schoolClass->id.':'.$student->id.':'.$teacher->id,
                        'recipient_user_id' => $teacher->id,
                        'recipient_name' => $teacher->name,
                        'role_label' => (string) __('Lecturer'),
                        'class_id' => $schoolClass->id,
                        'class_title' => $schoolClass->title,
                        'student_id' => $student->id,
                        'student_name' => $student->full_name,
                    ]);
                }
            }
        }

        // 2. Parent -> Teachers of classes where linked children hold active enrollments
        if ($user->hasRole(RoleName::Parent->value)) {
            $children = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereHas('guardians', fn ($q) => $q->where('guardians.user_id', $user->id))
                ->get();

            foreach ($children as $child) {
                if ($child->isSuspended() || $child->hasLeft()) {
                    continue;
                }

                $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
                    ->with(['schoolClass.teacher'])
                    ->where('institution_id', $institutionId)
                    ->where('student_id', $child->id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->get();

                foreach ($enrollments as $enrollment) {
                    $schoolClass = $enrollment->schoolClass;
                    $teacher = $schoolClass?->teacher;
                    if ($schoolClass === null || $teacher === null) {
                        continue;
                    }

                    if (! $this->canUsersChatInClass($user, $teacher, $schoolClass, $child)) {
                        continue;
                    }

                    $pushUnique([
                        'key' => $schoolClass->id.':'.$child->id.':'.$teacher->id,
                        'recipient_user_id' => $teacher->id,
                        'recipient_name' => $teacher->name,
                        'role_label' => (string) __('Class Teacher'),
                        'class_id' => $schoolClass->id,
                        'class_title' => $schoolClass->title,
                        'student_id' => $child->id,
                        'student_name' => $child->full_name,
                    ]);
                }
            }
        }

        // 3. Teacher -> Active enrolled Institute students & linked Guardians across taught classes
        if ($user->hasRole(RoleName::Teacher->value)) {
            $taughtClasses = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('teacher_id', $user->id)
                ->orderBy('title')
                ->get();

            foreach ($taughtClasses as $schoolClass) {
                $kind = $schoolClass->kind instanceof ClassKind
                    ? $schoolClass->kind
                    : ClassKind::tryFrom((string) $schoolClass->kind);

                $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
                    ->with([
                        'student' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                        'student.user' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                        'student.guardians.user' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                    ])
                    ->where('institution_id', $institutionId)
                    ->where('class_id', $schoolClass->id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->get();

                foreach ($enrollments as $enrollment) {
                    $student = $enrollment->student;
                    if ($student === null || $student->isSuspended() || $student->hasLeft()) {
                        continue;
                    }

                    if ($kind !== ClassKind::NurseryGroup && $student->user !== null) {
                        if ($this->canUsersChatInClass($user, $student->user, $schoolClass, $student)) {
                            $pushUnique([
                                'key' => $schoolClass->id.':'.$student->id.':'.$student->user->id,
                                'recipient_user_id' => $student->user->id,
                                'recipient_name' => $student->full_name,
                                'role_label' => (string) __('Student'),
                                'class_id' => $schoolClass->id,
                                'class_title' => $schoolClass->title,
                                'student_id' => $student->id,
                                'student_name' => $student->full_name,
                            ]);
                        }
                    }

                    foreach ($student->guardians as $guardian) {
                        $guardianUser = $guardian->user;
                        if ($guardianUser === null) {
                            continue;
                        }

                        if ($this->canUsersChatInClass($user, $guardianUser, $schoolClass, $student)) {
                            $pushUnique([
                                'key' => $schoolClass->id.':'.$student->id.':'.$guardianUser->id,
                                'recipient_user_id' => $guardianUser->id,
                                'recipient_name' => $guardianUser->name,
                                'role_label' => (string) __('Parent of :child', ['child' => $student->first_name]),
                                'class_id' => $schoolClass->id,
                                'class_title' => $schoolClass->title,
                                'student_id' => $student->id,
                                'student_name' => $student->full_name,
                            ]);
                        }
                    }
                }
            }
        }

        return $contacts->sortBy('recipient_name')->values();
    }

    /**
     * Re-verify participant status, enrollment, and institution settings before sending.
     *
     * @throws AuthorizationException
     */
    public function guardParticipantCanSend(ChatThread $thread, User $sender): void
    {
        if (! $this->isChatEnabled((int) $thread->institution_id)) {
            throw new AuthorizationException(__('Private chat is currently disabled for this institution.'));
        }

        if (! $thread->isActive()) {
            throw new AuthorizationException(__('This chat thread has been closed.'));
        }

        if (! $thread->isParticipant($sender)) {
            throw new AuthorizationException(__('You are not authorized to send messages in this chat thread.'));
        }

        $schoolClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)->find($thread->class_id);
        $teacher = User::withoutGlobalScope(InstitutionScope::class)->find($thread->teacher_id);
        $student = Student::withoutGlobalScope(InstitutionScope::class)->find($thread->student_id);

        if ($schoolClass === null || $teacher === null || $student === null) {
            throw new AuthorizationException(__('Thread participants or class no longer exist.'));
        }

        $counterparty = $thread->isParentThread()
            ? User::withoutGlobalScope(InstitutionScope::class)->find($thread->guardian_user_id)
            : ($student->user_id !== null ? User::withoutGlobalScope(InstitutionScope::class)->find($student->user_id) : null);

        if ($counterparty === null) {
            throw new AuthorizationException(__('Counterparty account is unavailable.'));
        }

        $eval = $this->evaluateDirectPair($teacher, $counterparty, $schoolClass, $student);
        if (! $eval['allowed']) {
            throw new AuthorizationException($eval['message']);
        }
    }

    private function hasActiveEnrollment(int $institutionId, int $classId, int $studentId): bool
    {
        return Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('class_id', $classId)
            ->where('student_id', $studentId)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();
    }

    private function resolveEnrolledChildForGuardian(int $institutionId, int $classId, int $guardianUserId): ?Student
    {
        return Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereHas('guardians', fn ($q) => $q->where('guardians.user_id', $guardianUserId))
            ->whereHas('enrollments', function ($q) use ($institutionId, $classId): void {
                $q->withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->where('class_id', $classId)
                    ->where('status', EnrollmentStatus::Active->value);
            })
            ->first();
    }
}
