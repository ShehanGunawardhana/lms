<?php

declare(strict_types=1);

namespace App\Livewire\Shared;

use App\Enums\RoleName;
use App\Exceptions\FileUploadException;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ChatThreadService;
use App\Services\FileService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class ChatInbox extends Component
{
    use WithFileUploads;

    public ?int $activeThreadId = null;

    public string $threadSearch = '';

    public string $contactSearch = '';

    public string $messageBody = '';

    public mixed $attachment = null;

    public bool $showNewChatModal = false;

    public bool $showReportModal = false;

    public ?int $reportingMessageId = null;

    public string $reportReason = '';

    public bool $showAvailabilityModal = false;

    public string $availabilityStart = '08:00';

    public string $availabilityEnd = '17:00';

    /** @var list<int> */
    public array $availabilityDays = [1, 2, 3, 4, 5];

    public bool $availabilityBlockOutside = false;

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function mount(?int $thread = null, ?ChatThreadService $chatService = null): void
    {
        $user = $this->requireChatUser();
        $service = $chatService ?? app(ChatThreadService::class);

        if ($thread !== null) {
            /** @var ChatThread $requested */
            $requested = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->with('student')
                ->findOrFail($thread);

            if (! Gate::forUser($user)->allows('view', $requested)) {
                abort(403, __('You are not authorized to access this chat thread.'));
            }

            $this->activeThreadId = $requested->id;
            $service->markThreadRead($requested, $user);

            return;
        }

        $firstThread = $service->getThreadsForUser($user)->first();
        if ($firstThread !== null) {
            $this->activeThreadId = $firstThread->id;
            $service->markThreadRead($firstThread, $user);
        }
    }

    public function selectThread(int $threadId, ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();

        /** @var ChatThread $thread */
        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->with('student')
            ->findOrFail($threadId);

        if (! Gate::forUser($user)->allows('view', $thread)) {
            abort(403, __('You are not authorized to access this chat thread.'));
        }

        $this->activeThreadId = $thread->id;
        $service->markThreadRead($thread, $user);

        $this->dispatch('chat-thread-switched', threadId: $thread->id);
    }

    public function openNewChatModal(): void
    {
        $this->errorMessage = '';
        $this->contactSearch = '';
        $this->showNewChatModal = true;
    }

    public function closeNewChatModal(): void
    {
        $this->showNewChatModal = false;
    }

    public function startConversation(
        int $recipientUserId,
        int $classId,
        ?int $studentId = null,
        ?ChatThreadService $chatService = null,
    ): void {
        $this->errorMessage = '';
        $user = $this->requireChatUser();
        $service = $chatService ?? app(ChatThreadService::class);

        $institutionId = (int) $user->institution_id;

        $recipient = User::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->find($recipientUserId);

        $schoolClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->find($classId);

        $student = $studentId !== null
            ? Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->find($studentId)
            : null;

        if ($recipient === null || $schoolClass === null || ($studentId !== null && $student === null)) {
            abort(403, __('Conversation counterparty or class not found in your institution.'));
        }

        try {
            $thread = $service->openOrGetThread($user, $recipient, $schoolClass, $student);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $this->activeThreadId = $thread->id;
        $this->showNewChatModal = false;
        $service->markThreadRead($thread, $user);

        $this->dispatch('chat-thread-switched', threadId: $thread->id);
    }

    public function clearAttachment(): void
    {
        $this->attachment = null;
    }

    public function sendMessage(ChatThreadService $service, FileService $fileService): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();
        if ($this->activeThreadId === null) {
            $this->errorMessage = __('Select a conversation first.');

            return;
        }

        /** @var ChatThread $thread */
        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->with('student')
            ->findOrFail($this->activeThreadId);

        if (! Gate::forUser($user)->allows('view', $thread)) {
            abort(403, __('You are not authorized to access this chat thread.'));
        }

        $hasText = trim($this->messageBody) !== '';
        $hasFile = $this->attachment !== null;

        if (! $hasText && ! $hasFile) {
            $this->errorMessage = __('Please enter a message or attach a file.');

            return;
        }

        $fileAsset = null;
        if ($hasFile) {
            $this->validate([
                'attachment' => ['file', 'max:51200'],
            ]);

            try {
                $fileAsset = $fileService->store(
                    $this->attachment,
                    'chat_attachment',
                    ['pdf', 'jpg', 'jpeg', 'png', 'zip'],
                    $user,
                );
            } catch (FileUploadException $e) {
                $this->errorMessage = $e->getMessage();

                return;
            }
        }

        try {
            $service->sendMessage(
                thread: $thread,
                sender: $user,
                body: $hasText ? $this->messageBody : null,
                fileAsset: $fileAsset,
            );
        } catch (AuthorizationException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->messageBody = '';
        $this->attachment = null;
        $this->dispatch('chat-message-appended');
    }

    public function closeActiveThread(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $user = $this->requireChatUser();
        if ($this->activeThreadId === null) {
            return;
        }

        /** @var ChatThread $thread */
        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)->findOrFail($this->activeThreadId);

        try {
            $service->closeThread($thread, $user);
            $this->statusMessage = __('Conversation closed.');
        } catch (AuthorizationException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function refreshMessages(ChatThreadService $service): void
    {
        $user = $this->requireChatUser();
        if ($this->activeThreadId === null) {
            return;
        }

        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->with('student')
            ->find($this->activeThreadId);

        if ($thread !== null && Gate::forUser($user)->allows('view', $thread)) {
            $service->markThreadRead($thread, $user);
        }
    }

    public function openReportModal(int $messageId): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();
        $message = $this->findMessageInInstitution($messageId, $user);

        if ($message === null || ! Gate::forUser($user)->allows('report', $message)) {
            abort(403, __('You are not authorized to report this message.'));
        }

        $this->reportingMessageId = $message->id;
        $this->reportReason = '';
        $this->showReportModal = true;
    }

    public function closeReportModal(): void
    {
        $this->showReportModal = false;
        $this->reportingMessageId = null;
        $this->reportReason = '';
    }

    public function submitReport(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();
        if ($this->reportingMessageId === null) {
            $this->closeReportModal();

            return;
        }

        $message = $this->findMessageInInstitution($this->reportingMessageId, $user);
        if ($message === null) {
            abort(403, __('Message not found in your institution.'));
        }

        try {
            $service->reportMessage($message, $user, $this->reportReason);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->closeReportModal();
        $this->statusMessage = __('Message reported and flagged for administrator review.');
    }

    public function openAvailabilityModal(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();
        if (! $user->hasRole(RoleName::Teacher->value)) {
            abort(403, __('Only teachers and lecturers can configure availability hours.'));
        }

        $current = $service->getTeacherAvailability($user);
        if ($current['configured'] && $current['source'] === 'teacher') {
            $this->availabilityStart = $current['start'] ?? '08:00';
            $this->availabilityEnd = $current['end'] ?? '17:00';
            $this->availabilityDays = $current['days'] !== [] ? $current['days'] : [1, 2, 3, 4, 5];
            $this->availabilityBlockOutside = $current['block_outside_hours'];
        } else {
            $this->availabilityStart = '08:00';
            $this->availabilityEnd = '17:00';
            $this->availabilityDays = [1, 2, 3, 4, 5];
            $this->availabilityBlockOutside = false;
        }

        $this->showAvailabilityModal = true;
    }

    public function closeAvailabilityModal(): void
    {
        $this->showAvailabilityModal = false;
    }

    public function saveAvailabilityHours(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();

        try {
            $service->saveTeacherAvailability(
                teacher: $user,
                start: $this->availabilityStart,
                end: $this->availabilityEnd,
                days: $this->availabilityDays,
                blockOutsideHours: $this->availabilityBlockOutside,
            );
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->showAvailabilityModal = false;
        $this->statusMessage = __('Availability hours updated.');
    }

    public function clearAvailabilityHours(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireChatUser();

        try {
            $service->saveTeacherAvailability($user, null, null, [], false, clear: true);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $this->showAvailabilityModal = false;
        $this->statusMessage = __('Availability hours cleared (available anytime).');
    }

    public function render(ChatThreadService $service): View
    {
        $user = $this->requireChatUser();
        $institutionId = $user->institution_id !== null ? (int) $user->institution_id : null;
        $chatEnabled = $service->isChatEnabled($institutionId);

        $allThreads = $service->getThreadsForUser($user);
        $unreadCounts = $service->getUnreadCountsByThread($allThreads, $user);

        $cleanSearch = strtolower(trim($this->threadSearch));
        $filteredThreads = $cleanSearch !== ''
            ? $allThreads->filter(function (ChatThread $t) use ($cleanSearch, $user): bool {
                $counterpartyName = $this->resolveCounterpartyName($t, $user);
                $classTitle = (string) ($t->schoolClass->title ?? '');
                $studentName = (string) ($t->student->full_name ?? '');

                return str_contains(strtolower($counterpartyName), $cleanSearch)
                    || str_contains(strtolower($classTitle), $cleanSearch)
                    || str_contains(strtolower($studentName), $cleanSearch);
            })->values()
            : $allThreads;

        $activeThread = null;
        /** @var EloquentCollection<int, ChatMessage> $messages */
        $messages = new EloquentCollection;

        if ($this->activeThreadId !== null) {
            $candidate = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->with(['schoolClass', 'student', 'teacher', 'guardian'])
                ->where('institution_id', $institutionId)
                ->find($this->activeThreadId);

            if ($candidate !== null && Gate::forUser($user)->allows('view', $candidate)) {
                $activeThread = $candidate;
                $messages = ChatMessage::withoutGlobalScope(InstitutionScope::class)
                    ->with(['sender', 'fileAsset', 'reports'])
                    ->where('institution_id', $institutionId)
                    ->where('thread_id', $activeThread->id)
                    ->orderBy('id')
                    ->get();
            }
        }

        $contacts = $this->showNewChatModal
            ? $service->getPermittedContactsForUser($user)
            : collect();

        $cleanContactSearch = strtolower(trim($this->contactSearch));
        if ($cleanContactSearch !== '') {
            $contacts = $contacts->filter(function (array $c) use ($cleanContactSearch): bool {
                return str_contains(strtolower($c['recipient_name']), $cleanContactSearch)
                    || str_contains(strtolower($c['class_title']), $cleanContactSearch)
                    || str_contains(strtolower($c['student_name']), $cleanContactSearch);
            })->values();
        }

        $activeAvailability = $activeThread?->teacher !== null
            ? $service->getTeacherAvailability($activeThread->teacher, $institutionId)
            : null;

        $isBlockedByHours = $activeThread !== null
            && $activeAvailability !== null
            && $activeAvailability['configured']
            && $activeAvailability['block_outside_hours']
            && ! $activeAvailability['is_available_now']
            && (int) $user->id !== (int) $activeThread->teacher_id;

        $reportingMessage = $this->reportingMessageId !== null
            ? $messages->firstWhere('id', $this->reportingMessageId)
            : null;

        return view('livewire.shared.chat-inbox', [
            'currentUser' => $user,
            'isTeacherUser' => $user->hasRole(RoleName::Teacher->value),
            'chatEnabled' => $chatEnabled,
            'threads' => $filteredThreads,
            'unreadCounts' => $unreadCounts,
            'activeThread' => $activeThread,
            'activeAvailability' => $activeAvailability,
            'isBlockedByHours' => $isBlockedByHours,
            'messages' => $messages,
            'contacts' => $contacts,
            'reportingMessage' => $reportingMessage,
            'canSendActive' => $activeThread !== null && Gate::forUser($user)->allows('sendMessage', $activeThread),
        ]);
    }

    private function findMessageInInstitution(int $messageId, User $user): ?ChatMessage
    {
        if ($user->institution_id === null) {
            return null;
        }

        return ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', (int) $user->institution_id)
            ->find($messageId);
    }

    private function resolveCounterpartyName(ChatThread $thread, User $viewer): string
    {
        if ((int) $viewer->id === (int) $thread->teacher_id) {
            if ($thread->isParentThread()) {
                return (string) ($thread->guardian->name ?? __('Parent'));
            }

            return (string) ($thread->student->full_name ?? __('Student'));
        }

        return (string) ($thread->teacher->name ?? __('Lecturer'));
    }

    private function requireChatUser(): User
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::Teacher->value,
            RoleName::Parent->value,
            RoleName::Student->value,
        ])) {
            abort(403, __('Private chat is restricted to lecturers, teachers, parents, and enrolled students.'));
        }

        return $user;
    }
}
