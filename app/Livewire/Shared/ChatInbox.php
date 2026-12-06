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
                    ->with(['sender', 'fileAsset'])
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

        return view('livewire.shared.chat-inbox', [
            'currentUser' => $user,
            'chatEnabled' => $chatEnabled,
            'threads' => $filteredThreads,
            'unreadCounts' => $unreadCounts,
            'activeThread' => $activeThread,
            'messages' => $messages,
            'contacts' => $contacts,
            'canSendActive' => $activeThread !== null && Gate::forUser($user)->allows('sendMessage', $activeThread),
        ]);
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
