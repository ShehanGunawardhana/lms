<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ChatReportStatus;
use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Events\ChatMessageSent;
use App\Events\ChatThreadRead;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\Enrollment;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

        $this->dispatchNewMessagePortalNotification($thread, $loaded, $sender);

        return $loaded;
    }

    private function dispatchNewMessagePortalNotification(ChatThread $thread, ChatMessage $message, User $sender): void
    {
        $thread->loadMissing([
            'schoolClass',
            'teacher' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
            'guardian' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
            'student.user' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
        ]);

        $recipient = (int) $sender->id === (int) $thread->teacher_id
            ? ($thread->isParentThread() ? $thread->guardian : $thread->student?->user)
            : $thread->teacher;

        if ($recipient === null || (int) $recipient->id === (int) $sender->id || $recipient->isSuspended() || $recipient->isDeactivated()) {
            return;
        }

        $preview = $message->body !== null && trim($message->body) !== ''
            ? mb_strimwidth(trim($message->body), 0, 120, '...')
            : __('Sent a file attachment');

        app(NotificationService::class)->send(
            user: $recipient,
            eventType: 'chat_message',
            title: __('💬 New Message from :sender', ['sender' => $sender->name]),
            message: __(':class: :preview', [
                'class' => $thread->schoolClass->title ?? __('Private Chat'),
                'preview' => $preview,
            ]),
            data: [
                'institution_id' => $thread->institution_id,
                'thread_id' => $thread->id,
                'message_id' => $message->id,
                'sender_id' => $sender->id,
            ],
            url: route('chat.index', ['thread' => $thread->id]),
        );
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
        $isAuditor = $actor->hasRole(RoleName::SuperAdmin->value)
            || ($sameInstitution && $actor->hasRole(RoleName::Admin->value) && $actor->can('chat.audit'));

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

        if ((int) $sender->id !== (int) $teacher->id) {
            $availability = $this->getTeacherAvailability($teacher, (int) $thread->institution_id);
            if ($availability['configured'] && $availability['block_outside_hours'] && ! $availability['is_available_now']) {
                throw new AuthorizationException(__('Messages can only be sent during the teacher\'s availability hours (:hours).', [
                    'hours' => $availability['label'] ?? '',
                ]));
            }
        }
    }

    /**
     * Report a chat message for child-safety review and flag it immediately (§11).
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function reportMessage(ChatMessage $message, User $reporter, string $reason): ChatReport
    {
        if (! Gate::forUser($reporter)->allows('report', $message)) {
            throw new AuthorizationException(__('You are not authorized to report this message.'));
        }

        $trimmedReason = trim($reason);
        if (mb_strlen($trimmedReason) < 5) {
            throw new InvalidArgumentException(__('Please provide a reason of at least 5 characters.'));
        }

        $alreadyOpen = ChatReport::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $message->institution_id)
            ->where('message_id', $message->id)
            ->where('reported_by', $reporter->id)
            ->where('status', ChatReportStatus::Open->value)
            ->exists();

        if ($alreadyOpen) {
            throw new InvalidArgumentException(__('You have already reported this message for review.'));
        }

        /** @var ChatReport $report */
        $report = DB::transaction(function () use ($message, $reporter, $trimmedReason): ChatReport {
            $created = ChatReport::create([
                'institution_id' => $message->institution_id,
                'message_id' => $message->id,
                'reported_by' => $reporter->id,
                'reason' => $trimmedReason,
                'status' => ChatReportStatus::Open,
            ]);

            if ($message->flagged_at === null) {
                $message->update([
                    'flagged_at' => now(),
                    'flagged_by' => $reporter->id,
                ]);
            }

            return $created;
        });

        audit(
            'chat.message.reported',
            "Reported chat message #{$message->id} in thread #{$message->thread_id}",
            $report,
            [
                'thread_id' => $message->thread_id,
                'message_id' => $message->id,
                'report_id' => $report->id,
                'reason' => $trimmedReason,
            ],
            $reporter,
        );

        return $report;
    }

    /**
     * Resolve effective teacher availability hours (per-teacher TeacherProfile overrides institution `chat.hours`).
     *
     * @return array{
     *     configured: bool,
     *     source: 'teacher'|'institution'|null,
     *     start: string|null,
     *     end: string|null,
     *     days: list<int>,
     *     block_outside_hours: bool,
     *     timezone: string,
     *     label: string|null,
     *     is_available_now: bool
     * }
     */
    public function getTeacherAvailability(User $teacher, ?int $institutionId = null, ?CarbonInterface $at = null): array
    {
        $resolvedInstitutionId = $institutionId ?? ($teacher->institution_id !== null ? (int) $teacher->institution_id : null);
        $institution = $resolvedInstitutionId !== null ? Institution::query()->find($resolvedInstitutionId) : null;
        $timezone = $institution !== null && $institution->timezone !== '' ? $institution->timezone : config('app.timezone', 'UTC');

        $profile = TeacherProfile::withoutGlobalScope(InstitutionScope::class)
            ->when($resolvedInstitutionId !== null, fn ($q) => $q->where('institution_id', $resolvedInstitutionId))
            ->where('user_id', $teacher->id)
            ->first();

        $parsed = null;
        $source = null;

        if ($profile !== null && $profile->chat_hours !== null) {
            $parsed = $this->parseHoursConfig($profile->chat_hours);
            if ($parsed !== null) {
                $source = 'teacher';
            }
        }

        if ($parsed === null && $resolvedInstitutionId !== null) {
            $setting = Setting::query()
                ->where('institution_id', $resolvedInstitutionId)
                ->where('key', 'chat.hours')
                ->first();

            $rawInstitutionHours = $setting !== null ? $setting->getTypedValue() : config('portal.chat.hours');
            $parsed = $this->parseHoursConfig($rawInstitutionHours);
            if ($parsed !== null) {
                $source = 'institution';
            }
        } elseif ($parsed === null) {
            $parsed = $this->parseHoursConfig(config('portal.chat.hours'));
            if ($parsed !== null) {
                $source = 'institution';
            }
        }

        if ($parsed === null) {
            return [
                'configured' => false,
                'source' => null,
                'start' => null,
                'end' => null,
                'days' => [],
                'block_outside_hours' => false,
                'timezone' => $timezone,
                'label' => null,
                'is_available_now' => true,
            ];
        }

        $localNow = ($at ?? CarbonImmutable::now())->setTimezone($timezone);
        $isAvailable = $this->isWithinAvailabilityWindow(
            $parsed['start'],
            $parsed['end'],
            $parsed['days'],
            $localNow,
        );

        return [
            'configured' => true,
            'source' => $source,
            'start' => $parsed['start'],
            'end' => $parsed['end'],
            'days' => $parsed['days'],
            'block_outside_hours' => $parsed['block_outside_hours'],
            'timezone' => $timezone,
            'label' => $this->formatAvailabilityLabel($parsed['start'], $parsed['end'], $parsed['days'], $timezone),
            'is_available_now' => $isAvailable,
        ];
    }

    /**
     * Save or clear optional chat availability hours for a teacher/lecturer (§11).
     *
     * @param  list<int|string>  $days
     * @return array{start: string, end: string, days: list<int>, block_outside_hours: bool}|null
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function saveTeacherAvailability(
        User $teacher,
        ?string $start,
        ?string $end,
        array $days = [1, 2, 3, 4, 5],
        bool $blockOutsideHours = false,
        bool $clear = false,
    ): ?array {
        if (! $teacher->hasRole(RoleName::Teacher->value) || $teacher->institution_id === null) {
            throw new AuthorizationException(__('Only teachers and lecturers can configure availability hours.'));
        }

        /** @var TeacherProfile $profile */
        $profile = TeacherProfile::withoutGlobalScope(InstitutionScope::class)->firstOrCreate(
            [
                'institution_id' => (int) $teacher->institution_id,
                'user_id' => $teacher->id,
            ],
            [
                'portfolio_status' => 'draft',
            ],
        );

        if ($clear || trim((string) $start) === '' || trim((string) $end) === '') {
            $profile->update(['chat_hours' => null]);

            audit(
                'chat.availability.cleared',
                'Cleared teacher private chat availability hours',
                $profile,
                [],
                $teacher,
            );

            return null;
        }

        $cleanStart = trim((string) $start);
        $cleanEnd = trim((string) $end);

        if (! $this->isValidTimeString($cleanStart) || ! $this->isValidTimeString($cleanEnd) || $cleanStart === $cleanEnd) {
            throw new InvalidArgumentException(__('Please provide valid 24-hour start and end times (HH:MM) that differ.'));
        }

        $normalizedDays = array_values(array_unique(array_filter(
            array_map(static fn (int|string $d): int => (int) $d, $days),
            static fn (int $d): bool => $d >= 1 && $d <= 7,
        )));
        sort($normalizedDays);

        if ($normalizedDays === []) {
            throw new InvalidArgumentException(__('Select at least one day of the week for availability hours.'));
        }

        $payload = [
            'start' => $cleanStart,
            'end' => $cleanEnd,
            'days' => $normalizedDays,
            'block_outside_hours' => $blockOutsideHours,
        ];

        $profile->update(['chat_hours' => $payload]);

        audit(
            'chat.availability.updated',
            "Updated teacher private chat availability hours to {$cleanStart}-{$cleanEnd}",
            $profile,
            $payload,
            $teacher,
        );

        return $payload;
    }

    /**
     * Enforce `chat.retention_days` by soft-deleting expired unflagged messages while preserving flagged evidence (§11, §14).
     *
     * @return array{
     *     institutions: int,
     *     messages_soft_deleted: int,
     *     messages_skipped_flagged: int,
     *     threads_soft_deleted: int
     * }
     */
    public function enforceRetention(?int $institutionId = null, ?int $retentionDaysOverride = null): array
    {
        $institutions = Institution::query()
            ->when($institutionId !== null, fn ($q) => $q->where('id', $institutionId))
            ->get();

        $summary = [
            'institutions' => $institutions->count(),
            'messages_soft_deleted' => 0,
            'messages_skipped_flagged' => 0,
            'threads_soft_deleted' => 0,
        ];

        foreach ($institutions as $institution) {
            $days = $retentionDaysOverride ?? $this->resolveRetentionDays($institution->id);
            if ($days <= 0) {
                continue;
            }

            $cutoff = now()->subDays($days);

            $skippedFlagged = ChatMessage::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institution->id)
                ->whereNull('deleted_at')
                ->where('created_at', '<', $cutoff)
                ->where(function ($q): void {
                    $q->whereNotNull('flagged_at')
                        ->orWhereHas('reports', static fn ($rq) => $rq->where('status', ChatReportStatus::Open->value));
                })
                ->count();

            $deletedMessages = ChatMessage::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institution->id)
                ->whereNull('deleted_at')
                ->where('created_at', '<', $cutoff)
                ->whereNull('flagged_at')
                ->whereDoesntHave('reports', static fn ($rq) => $rq->where('status', ChatReportStatus::Open->value))
                ->delete();

            $deletedMessagesCount = is_int($deletedMessages) ? $deletedMessages : 0;

            $deletedThreads = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institution->id)
                ->whereNull('deleted_at')
                ->where(function ($q) use ($cutoff): void {
                    $q->where('last_message_at', '<', $cutoff)
                        ->orWhere(function ($sq) use ($cutoff): void {
                            $sq->whereNull('last_message_at')
                                ->where('created_at', '<', $cutoff);
                        });
                })
                ->whereDoesntHave('messages', static fn ($mq) => $mq->whereNull('deleted_at'))
                ->whereDoesntHave('messages', static fn ($mq) => $mq->withTrashed()->whereNotNull('flagged_at'))
                ->delete();

            $deletedThreadsCount = is_int($deletedThreads) ? $deletedThreads : 0;

            $summary['messages_skipped_flagged'] += $skippedFlagged;
            $summary['messages_soft_deleted'] += $deletedMessagesCount;
            $summary['threads_soft_deleted'] += $deletedThreadsCount;

            if ($deletedMessagesCount > 0 || $deletedThreadsCount > 0) {
                audit(
                    'chat.retention.enforced',
                    "Enforced {$days}-day chat retention for institution '{$institution->name}'",
                    $institution,
                    [
                        'institution_id' => $institution->id,
                        'retention_days' => $days,
                        'messages_soft_deleted' => $deletedMessagesCount,
                        'messages_skipped_flagged' => $skippedFlagged,
                        'threads_soft_deleted' => $deletedThreadsCount,
                    ],
                );
            }
        }

        return $summary;
    }

    private function resolveRetentionDays(int $institutionId): int
    {
        $setting = Setting::query()
            ->where('institution_id', $institutionId)
            ->where('key', 'chat.retention_days')
            ->first();

        if ($setting !== null) {
            return (int) $setting->getTypedValue();
        }

        return (int) config('portal.chat.retention_days', 365);
    }

    /**
     * @return array{start: string, end: string, days: list<int>, block_outside_hours: bool}|null
     */
    private function parseHoursConfig(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || strtolower($trimmed) === 'null') {
                return null;
            }

            if (str_starts_with($trimmed, '{')) {
                $decoded = json_decode($trimmed, true);
                if (! is_array($decoded)) {
                    return null;
                }
                $raw = $decoded;
            } elseif (preg_match('/^(\d{2}:\d{2})\s*[-–]\s*(\d{2}:\d{2})$/', $trimmed, $matches) === 1) {
                return [
                    'start' => $matches[1],
                    'end' => $matches[2],
                    'days' => [1, 2, 3, 4, 5, 6, 7],
                    'block_outside_hours' => false,
                ];
            } else {
                return null;
            }
        }

        if (! is_array($raw)) {
            return null;
        }

        $start = isset($raw['start']) && is_string($raw['start']) ? trim($raw['start']) : '';
        $end = isset($raw['end']) && is_string($raw['end']) ? trim($raw['end']) : '';

        if (! $this->isValidTimeString($start) || ! $this->isValidTimeString($end) || $start === $end) {
            return null;
        }

        $rawDays = $raw['days'] ?? [1, 2, 3, 4, 5, 6, 7];
        $days = is_array($rawDays)
            ? array_values(array_unique(array_filter(
                array_map(static fn (mixed $d): int => (int) $d, $rawDays),
                static fn (int $d): bool => $d >= 1 && $d <= 7,
            )))
            : [1, 2, 3, 4, 5, 6, 7];
        sort($days);

        if ($days === []) {
            $days = [1, 2, 3, 4, 5, 6, 7];
        }

        $blockOutside = filter_var(
            $raw['block_outside_hours'] ?? ($raw['enforce'] ?? false),
            FILTER_VALIDATE_BOOLEAN,
        );

        return [
            'start' => $start,
            'end' => $end,
            'days' => $days,
            'block_outside_hours' => $blockOutside,
        ];
    }

    private function isValidTimeString(string $time): bool
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time) === 1) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<int>  $days
     */
    private function isWithinAvailabilityWindow(string $start, string $end, array $days, CarbonInterface $localNow): bool
    {
        if (! in_array($localNow->dayOfWeekIso, $days, true)) {
            return false;
        }

        $currentMinutes = ($localNow->hour * 60) + $localNow->minute;
        [$sHour, $sMin] = array_map('intval', explode(':', $start));
        [$eHour, $eMin] = array_map('intval', explode(':', $end));

        $startMinutes = ($sHour * 60) + $sMin;
        $endMinutes = ($eHour * 60) + $eMin;

        if ($startMinutes < $endMinutes) {
            return $currentMinutes >= $startMinutes && $currentMinutes <= $endMinutes;
        }

        return $currentMinutes >= $startMinutes || $currentMinutes <= $endMinutes;
    }

    /**
     * @param  list<int>  $days
     */
    private function formatAvailabilityLabel(string $start, string $end, array $days, string $timezone): string
    {
        $dayNames = [
            1 => __('Mon'),
            2 => __('Tue'),
            3 => __('Wed'),
            4 => __('Thu'),
            5 => __('Fri'),
            6 => __('Sat'),
            7 => __('Sun'),
        ];

        $daysLabel = count($days) === 7
            ? __('Daily')
            : ($days === [1, 2, 3, 4, 5]
                ? __('Mon–Fri')
                : implode(', ', array_map(static fn (int $d): string => (string) ($dayNames[$d] ?? $d), $days)));

        return "{$daysLabel}, {$start}–{$end} ({$timezone})";
    }

    /**
     * Record that an authorized auditor opened the chat audit console (§11, §14).
     *
     * @throws AuthorizationException
     */
    public function recordAuditDirectoryView(User $auditor, ?int $institutionId = null): void
    {
        if (! $auditor->hasRole(RoleName::SuperAdmin->value) && ! $auditor->can('chat.audit')) {
            throw new AuthorizationException(__('You do not have permission to audit private chats.'));
        }

        $targetInstitutionId = $institutionId ?? ($auditor->institution_id !== null ? (int) $auditor->institution_id : null);

        audit(
            'chat.audit.directory_viewed',
            'Opened admin private chat audit console',
            $auditor,
            ['institution_id' => $targetInstitutionId],
            $auditor,
        );
    }

    /**
     * Authorize and audit-log inspection of a private 1:1 chat thread by a `chat.audit` administrator (§11, §14).
     *
     * @throws AuthorizationException
     */
    public function viewThreadAudit(ChatThread $thread, User $auditor, string $context = 'audit_inspection'): ChatThread
    {
        if (! Gate::forUser($auditor)->allows('audit', $thread)) {
            throw new AuthorizationException(__('You are not authorized to audit this chat thread.'));
        }

        audit(
            'chat.audit.thread_viewed',
            "Audited private chat thread #{$thread->id}",
            $thread,
            [
                'institution_id' => $thread->institution_id,
                'thread_id' => $thread->id,
                'class_id' => $thread->class_id,
                'teacher_id' => $thread->teacher_id,
                'student_id' => $thread->student_id,
                'guardian_user_id' => $thread->guardian_user_id,
                'context' => $context,
            ],
            $auditor,
        );

        return $thread->fresh(['schoolClass', 'student', 'teacher', 'guardian']) ?? $thread;
    }

    /**
     * Review or dismiss a flagged chat report with audit trail and optional thread closure (§11, §14).
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function reviewChatReport(
        ChatReport $report,
        User $reviewer,
        ChatReportStatus $decision,
        ?string $notes = null,
        bool $clearMessageFlag = false,
        bool $closeThread = false,
    ): ChatReport {
        if (! Gate::forUser($reviewer)->allows('review', $report)) {
            throw new AuthorizationException(__('You are not authorized to review this chat report.'));
        }

        if ($decision === ChatReportStatus::Open) {
            throw new InvalidArgumentException(__('A report decision must be Reviewed or Dismissed.'));
        }

        $trimmedNotes = $notes !== null ? trim($notes) : null;
        if ($trimmedNotes === '') {
            $trimmedNotes = null;
        }

        $flagCleared = false;
        $threadClosed = false;

        DB::transaction(function () use (
            $report,
            $reviewer,
            $decision,
            $trimmedNotes,
            $clearMessageFlag,
            $closeThread,
            &$flagCleared,
            &$threadClosed,
        ): void {
            $report->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'resolution_notes' => $trimmedNotes,
            ]);

            /** @var ChatMessage|null $message */
            $message = $report->message()
                ->withoutGlobalScope(InstitutionScope::class)
                ->withTrashed()
                ->first();

            if ($message !== null && $decision === ChatReportStatus::Dismissed && $clearMessageFlag) {
                $otherOpenReports = ChatReport::withoutGlobalScope(InstitutionScope::class)
                    ->where('message_id', $message->id)
                    ->where('id', '!=', $report->id)
                    ->where('status', ChatReportStatus::Open->value)
                    ->exists();

                if (! $otherOpenReports && $message->flagged_at !== null) {
                    $message->update([
                        'flagged_at' => null,
                        'flagged_by' => null,
                    ]);
                    $flagCleared = true;
                }
            }

            if ($closeThread && $message !== null) {
                /** @var ChatThread|null $thread */
                $thread = $message->thread()
                    ->withoutGlobalScope(InstitutionScope::class)
                    ->withTrashed()
                    ->first();

                if ($thread !== null && $thread->status !== ChatThreadStatus::Closed) {
                    $this->closeThread($thread, $reviewer);
                    $threadClosed = true;
                }
            }
        });

        audit(
            'chat.report.reviewed',
            "Marked chat report #{$report->id} as {$decision->value}",
            $report,
            [
                'institution_id' => $report->institution_id,
                'report_id' => $report->id,
                'message_id' => $report->message_id,
                'decision' => $decision->value,
                'resolution_notes' => $trimmedNotes,
                'flag_cleared' => $flagCleared,
                'thread_closed' => $threadClosed,
            ],
            $reviewer,
        );

        return $report->fresh(['message.thread', 'reporter', 'reviewer']) ?? $report;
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
