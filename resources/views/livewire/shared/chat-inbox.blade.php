<div
    class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5"
    x-data="chatInboxController({
        activeThreadId: {{ $activeThread?->id ?? 'null' }}
    })"
    x-on:chat-thread-switched.window="onThreadSwitched($event.detail)"
    x-on:chat-message-appended.window="scrollToBottom()"
    @if ($chatEnabled)
        wire:poll.4s="refreshMessages"
    @endif
>
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Private Class Chat') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('One-to-one private messaging scoped to your enrolled classes (§11).') }}
            </p>
        </div>

        @if ($chatEnabled)
            <div class="flex flex-wrap items-center gap-2.5">
                @if ($isTeacherUser)
                    <button
                        type="button"
                        wire:click="openAvailabilityModal"
                        class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer"
                    >
                        🕒 {{ __('Availability Hours') }}
                    </button>
                @endif
                <button
                    type="button"
                    wire:click="openNewChatModal"
                    class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700 transition cursor-pointer"
                >
                    + {{ __('New Conversation') }}
                </button>
            </div>
        @endif
    </div>

    @if (! $chatEnabled)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-center text-sm font-medium text-amber-800">
            {{ __('Private chat has been disabled by your institution administrator.') }}
        </div>
    @else
        @if ($statusMessage !== '')
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                {{ $statusMessage }}
            </div>
        @endif

        @if ($errorMessage !== '')
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
                {{ $errorMessage }}
            </div>
        @endif

        {{-- Two-Column Inbox Layout --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
            {{-- Threads Sidebar --}}
            <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 shadow-sm flex flex-col overflow-hidden min-h-[260px] lg:min-h-[520px]">
                <div class="p-3.5 border-b border-slate-200 bg-slate-50">
                    <label for="chat-thread-search" class="sr-only">{{ __('Search conversations or classes') }}</label>
                    <input
                        id="chat-thread-search"
                        type="text"
                        wire:model.live.debounce.300ms="threadSearch"
                        placeholder="{{ __('Search conversations or classes...') }}"
                        class="w-full min-h-[44px] rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
                    />
                </div>

                <div class="divide-y divide-slate-100 overflow-y-auto flex-1">
                    @forelse ($threads as $threadItem)
                        @php
                            $isSelected = $activeThread !== null && $activeThread->id === $threadItem->id;
                            $isTeacherViewer = (int) $currentUser->id === (int) $threadItem->teacher_id;
                            $counterpartyName = $isTeacherViewer
                                ? ($threadItem->isParentThread()
                                    ? ($threadItem->guardian?->name ?? __('Parent'))
                                    : ($threadItem->student?->full_name ?? __('Student')))
                                : ($threadItem->teacher?->name ?? __('Lecturer'));
                            $counterpartyRole = $isTeacherViewer
                                ? ($threadItem->isParentThread() ? __('Parent') : __('Student'))
                                : ($threadItem->isParentThread() ? __('Teacher') : __('Lecturer'));
                            $unread = $unreadCounts[$threadItem->id] ?? 0;
                            $latest = $threadItem->latestMessage;
                        @endphp
                        <button
                            type="button"
                            wire:click="selectThread({{ $threadItem->id }})"
                            class="w-full text-left px-4 py-3.5 transition cursor-pointer flex items-start justify-between gap-3 {{ $isSelected ? 'bg-brand-50/80 border-l-4 border-l-brand-600' : 'hover:bg-slate-50' }}"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-sm text-slate-900 truncate">{{ $counterpartyName }}</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 shrink-0">
                                        {{ $counterpartyRole }}
                                    </span>
                                </div>
                                <div class="text-xs font-medium text-indigo-700 truncate">
                                    {{ $threadItem->schoolClass?->title ?? __('Class') }}
                                    @if ($threadItem->isParentThread() && $threadItem->student)
                                        · {{ $threadItem->student->first_name }}
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 truncate">
                                    @if ($latest !== null)
                                        {{ $latest->body ? $latest->body : ($latest->file_id ? __('📎 File attachment') : '') }}
                                    @else
                                        {{ __('No messages yet') }}
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-col items-end gap-1 shrink-0">
                                @if ($unread > 0)
                                    <span class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full bg-brand-600 text-white text-[11px] font-bold">
                                        {{ $unread }}
                                    </span>
                                @endif
                                @if (! $threadItem->isActive())
                                    <span class="text-[10px] font-semibold text-amber-700">{{ __('Closed') }}</span>
                                @endif
                            </div>
                        </button>
                    @empty
                        <div class="p-8 text-center text-sm text-slate-500 space-y-3">
                            <p>{{ __('No conversations started yet.') }}</p>
                            <button
                                type="button"
                                wire:click="openNewChatModal"
                                class="text-xs font-bold text-brand-600 hover:text-brand-800 underline cursor-pointer"
                            >
                                {{ __('Start a class conversation') }}
                            </button>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Active Conversation Pane --}}
            <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm flex flex-col overflow-hidden min-h-[520px]">
                @if ($activeThread === null)
                    <div class="flex-1 flex flex-col items-center justify-center p-10 text-center text-slate-500 space-y-2">
                        <div class="text-3xl">💬</div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Select a conversation or start a new one') }}</p>
                        <p class="text-xs max-w-sm">
                            {{ __('Messages are 1:1 between enrolled students and their class lecturers, or parents and teachers.') }}
                        </p>
                    </div>
                @else
                    @php
                        $isTeacherHeader = (int) $currentUser->id === (int) $activeThread->teacher_id;
                        $headerName = $isTeacherHeader
                            ? ($activeThread->isParentThread()
                                ? ($activeThread->guardian?->name ?? __('Parent'))
                                : ($activeThread->student?->full_name ?? __('Student')))
                            : ($activeThread->teacher?->name ?? __('Lecturer'));
                    @endphp
                    {{-- Conversation Header --}}
                    <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-slate-900">{{ $headerName }}</h2>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $activeThread->status->badgeClass() }}">
                                    {{ $activeThread->status->label() }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500">
                                {{ $activeThread->schoolClass?->title ?? '' }}
                                @if ($activeThread->isParentThread() && $activeThread->student)
                                    · {{ __('Regarding child') }}: {{ $activeThread->student->full_name }}
                                @endif
                            </p>
                            @if ($activeAvailability !== null && $activeAvailability['configured'])
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                                    <span class="text-slate-500">
                                        🕒 {{ __('Teacher hours') }}: {{ $activeAvailability['label'] }}
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full font-semibold {{ $activeAvailability['is_available_now'] ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                        {{ $activeAvailability['is_available_now'] ? __('Available now') : __('Outside availability hours') }}
                                    </span>
                                </div>
                            @endif
                        </div>

                        @if ($isTeacherHeader && $activeThread->isActive())
                            <button
                                type="button"
                                wire:click="closeActiveThread"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                {{ __('Close Thread') }}
                            </button>
                        @endif
                    </div>

                    {{-- Message History --}}
                    <div
                        x-ref="messageFeed"
                        class="flex-1 p-5 space-y-4 overflow-y-auto max-h-[420px] bg-slate-50/40"
                    >
                        @forelse ($messages as $msg)
                            @php
                                $isMine = (int) $msg->sender_id === (int) $currentUser->id;
                                $attachmentUrl = $msg->getAttachmentDownloadUrl();
                            @endphp
                            <div class="flex {{ $isMine ? 'justify-end' : 'justify-start' }}">
                                <div class="max-w-[78%] space-y-1">
                                    <div class="rounded-2xl px-4 py-2.5 text-sm shadow-xs {{ $isMine ? 'bg-brand-600 text-white' : 'bg-white border border-slate-200 text-slate-800' }}">
                                        @if (! $isMine)
                                            <div class="text-[11px] font-bold text-slate-500 mb-0.5">
                                                {{ $msg->sender?->name ?? __('User') }}
                                            </div>
                                        @endif

                                        @if ($msg->body)
                                            <div class="whitespace-pre-wrap break-words">{{ $msg->body }}</div>
                                        @endif

                                        @if ($msg->fileAsset !== null)
                                            <div class="mt-2 rounded-xl px-3 py-2 text-xs flex items-center justify-between gap-3 {{ $isMine ? 'bg-brand-700/70 text-white' : 'bg-slate-100 text-slate-800' }}">
                                                <div class="truncate">
                                                    📎 {{ $msg->fileAsset->original_name }}
                                                    <span class="opacity-75">({{ number_format(max(1, (int) round($msg->fileAsset->size / 1024))) }} KB)</span>
                                                </div>
                                                @if ($attachmentUrl !== null)
                                                    <a
                                                        href="{{ $attachmentUrl }}"
                                                        target="_blank"
                                                        class="font-bold underline shrink-0 {{ $isMine ? 'text-white' : 'text-brand-700' }}"
                                                    >
                                                        {{ __('Download') }}
                                                    </a>
                                                @endif
                                            </div>
                                        @endif
                                    </div>

                                    <div class="text-[10px] font-mono text-slate-400 px-1 flex items-center gap-2 {{ $isMine ? 'justify-end' : 'justify-start' }}">
                                        <span>{{ $msg->created_at?->format('M j, H:i') }}</span>
                                        @if ($isMine)
                                            <span>{{ $msg->isRead() ? __('✓✓ Read') : __('✓ Sent') }}</span>
                                        @endif
                                        @if ($msg->isFlagged())
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 font-sans font-semibold">
                                                🚩 {{ __('Flagged') }}
                                            </span>
                                        @endif
                                        @if (! $isMine && \Illuminate\Support\Facades\Gate::forUser($currentUser)->allows('report', $msg))
                                            @php
                                                $alreadyReportedByMe = $msg->reports->contains(
                                                    fn ($r) => (int) $r->reported_by === (int) $currentUser->id && $r->status === \App\Enums\ChatReportStatus::Open
                                                );
                                            @endphp
                                            @if ($alreadyReportedByMe)
                                                <span class="font-sans text-rose-600 font-semibold">{{ __('Reported') }}</span>
                                            @else
                                                <button
                                                    type="button"
                                                    wire:click="openReportModal({{ $msg->id }})"
                                                    class="font-sans text-slate-500 hover:text-rose-600 underline cursor-pointer"
                                                >
                                                    {{ __('Report') }}
                                                </button>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-xs text-slate-400 py-10">
                                {{ __('No messages in this conversation yet. Send a greeting below!') }}
                            </div>
                        @endforelse
                    </div>

                    {{-- Composer --}}
                    <div class="p-4 border-t border-slate-200 bg-white space-y-2.5">
                        @if ($canSendActive && $activeAvailability !== null && $activeAvailability['configured'] && ! $activeAvailability['is_available_now'] && ! $isTeacherHeader)
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-medium text-amber-800">
                                {{ __('Outside teacher availability hours (:hours). Replies may be delayed.', ['hours' => $activeAvailability['label'] ?? '']) }}
                            </div>
                        @endif
                        @if ($canSendActive)
                            <form wire:submit.prevent="sendMessage" class="space-y-3">
                                @if ($attachment !== null)
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs text-indigo-900">
                                        <span>📎 {{ $attachment->getClientOriginalName() }}</span>
                                        <button
                                            type="button"
                                            wire:click="clearAttachment"
                                            class="font-bold text-rose-700 hover:underline cursor-pointer"
                                        >
                                            {{ __('Remove') }}
                                        </button>
                                    </div>
                                @endif

                                <div class="flex flex-col sm:flex-row gap-2.5">
                                    <textarea
                                        wire:model="messageBody"
                                        rows="2"
                                        placeholder="{{ __('Write a private message...') }}"
                                        class="flex-1 rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-brand-500 focus:ring-brand-500"
                                    ></textarea>

                                    <div class="flex sm:flex-col justify-between gap-2 shrink-0">
                                        <label class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                            <span>📎 {{ __('Attach') }}</span>
                                            <input
                                                type="file"
                                                wire:model="attachment"
                                                accept=".pdf,.jpg,.jpeg,.png,.zip"
                                                class="hidden"
                                            />
                                        </label>

                                        <button
                                            type="submit"
                                            wire:loading.attr="disabled"
                                            class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-5 py-2 text-xs font-bold text-white hover:bg-brand-700 transition cursor-pointer"
                                        >
                                            {{ __('Send') }}
                                        </button>
                                    </div>
                                </div>

                                <div wire:loading wire:target="attachment" class="text-xs font-medium text-brand-600">
                                    {{ __('Preparing attachment...') }}
                                </div>
                                @error('attachment') <span class="text-xs text-rose-600 block">{{ $message }}</span> @enderror
                            </form>
                        @elseif ($isBlockedByHours && $activeAvailability !== null)
                            <div class="text-center text-xs font-medium text-amber-700 py-2">
                                {{ __('Messages can only be sent during the teacher\'s availability hours (:hours).', ['hours' => $activeAvailability['label'] ?? '']) }}
                            </div>
                        @else
                            <div class="text-center text-xs font-medium text-amber-700 py-2">
                                {{ __('New messages cannot be sent in this thread (closed or enrollment inactive).') }}
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- New Conversation Modal (Strictly Permitted Pairs Only) --}}
    @if ($showNewChatModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('Start Private Conversation') }}</h3>
                        <p class="text-xs text-slate-500">{{ __('Select an eligible class lecturer, teacher, parent, or student.') }}</p>
                    </div>
                    <button type="button" wire:click="closeNewChatModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                <input
                    type="text"
                    wire:model.live.debounce.250ms="contactSearch"
                    placeholder="{{ __('Search name, class, or student...') }}"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                />

                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-xl">
                    @forelse ($contacts as $contact)
                        <button
                            type="button"
                            wire:click="startConversation({{ $contact['recipient_user_id'] }}, {{ $contact['class_id'] }}, {{ $contact['student_id'] }})"
                            class="w-full text-left px-4 py-3 hover:bg-slate-50 transition flex items-center justify-between gap-3 cursor-pointer"
                        >
                            <div>
                                <div class="text-sm font-bold text-slate-900">{{ $contact['recipient_name'] }}</div>
                                <div class="text-xs text-slate-500">{{ $contact['class_title'] }} · {{ $contact['student_name'] }}</div>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 shrink-0">
                                {{ $contact['role_label'] }}
                            </span>
                        </button>
                    @empty
                        <div class="p-6 text-center text-sm text-slate-500">
                            {{ __('No eligible class contacts found.') }}
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- Report Message Modal (§11, T-13.3) --}}
    @if ($showReportModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('Report Message') }}</h3>
                        <p class="text-xs text-slate-500">{{ __('Flag inappropriate or unsafe content for administrator audit review.') }}</p>
                    </div>
                    <button type="button" wire:click="closeReportModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                @if ($reportingMessage !== null)
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 space-y-1">
                        <div class="font-bold text-slate-900">{{ $reportingMessage->sender?->name ?? __('User') }}</div>
                        <div class="line-clamp-3">{{ $reportingMessage->body ?: __('📎 File attachment') }}</div>
                    </div>
                @endif

                @if ($errorMessage !== '')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800">
                        {{ $errorMessage }}
                    </div>
                @endif

                <form wire:submit.prevent="submitReport" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Reason for report') }}</label>
                        <textarea
                            wire:model="reportReason"
                            rows="3"
                            required
                            placeholder="{{ __('Describe why this message violates safety or chat guidelines...') }}"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-rose-500 focus:ring-rose-500"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            wire:click="closeReportModal"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white hover:bg-rose-700 cursor-pointer"
                        >
                            {{ __('Submit Report') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Optional Teacher Availability Hours Modal (§11, T-13.3) --}}
    @if ($showAvailabilityModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('Chat Availability Hours') }}</h3>
                        <p class="text-xs text-slate-500">{{ __('Let students and parents know when you are available to reply.') }}</p>
                    </div>
                    <button type="button" wire:click="closeAvailabilityModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                @if ($errorMessage !== '')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800">
                        {{ $errorMessage }}
                    </div>
                @endif

                <form wire:submit.prevent="saveAvailabilityHours" class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Start time') }}</label>
                            <input
                                type="time"
                                wire:model="availabilityStart"
                                required
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('End time') }}</label>
                            <input
                                type="time"
                                wire:model="availabilityEnd"
                                required
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">{{ __('Available days') }}</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dayNum => $dayLabel)
                                <label class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 cursor-pointer">
                                    <input type="checkbox" wire:model="availabilityDays" value="{{ $dayNum }}" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                                    <span>{{ __($dayLabel) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 cursor-pointer">
                        <input
                            type="checkbox"
                            wire:model="availabilityBlockOutside"
                            class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                        />
                        <span>{{ __('Pause student and parent messages outside these availability hours (you can still reply anytime).') }}</span>
                    </label>

                    <div class="flex items-center justify-between gap-2 pt-2">
                        <button
                            type="button"
                            wire:click="clearAvailabilityHours"
                            class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer"
                        >
                            {{ __('Clear hours') }}
                        </button>

                        <div class="flex gap-2">
                            <button
                                type="button"
                                wire:click="closeAvailabilityModal"
                                class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                            >
                                {{ __('Cancel') }}
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                            >
                                {{ __('Save Hours') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@script
<script>
    Alpine.data('chatInboxController', (initial) => ({
        activeThreadId: initial.activeThreadId,
        subscribedThreadId: null,

        init() {
            this.subscribeThread();
            this.scrollToBottom();
        },

        destroy() {
            if (this.subscribedThreadId && window.Echo) {
                window.Echo.leave('chat-thread.' + this.subscribedThreadId);
            }
        },

        onThreadSwitched(detail) {
            this.activeThreadId = detail.threadId;
            this.subscribeThread();
            this.$nextTick(() => this.scrollToBottom());
        },

        subscribeThread() {
            if (!window.Echo || !this.activeThreadId) {
                return;
            }
            if (this.subscribedThreadId && this.subscribedThreadId !== this.activeThreadId) {
                window.Echo.leave('chat-thread.' + this.subscribedThreadId);
            }
            if (this.subscribedThreadId === this.activeThreadId) {
                return;
            }
            this.subscribedThreadId = this.activeThreadId;
            window.Echo.private('chat-thread.' + this.activeThreadId)
                .listen('.chat.message.sent', () => this.$wire.refreshMessages())
                .listen('.chat.thread.read', () => this.$wire.refreshMessages());
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const feed = this.$refs.messageFeed;
                if (feed) {
                    feed.scrollTop = feed.scrollHeight;
                }
            });
        }
    }));
</script>
@endscript
