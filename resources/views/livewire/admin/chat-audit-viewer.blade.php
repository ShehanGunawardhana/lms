<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Header & Child-Safety Compliance Notice --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Chat Audit & Child-Safety Console') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Permission-protected read-only conversation oversight and report review (§11, §14).') }}
            </p>
        </div>

        <div class="inline-flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800">
            <span>🛡️</span>
            <span>{{ __('Every thread inspection and report decision is logged in the audit trail.') }}</span>
        </div>
    </div>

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

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Open Reports') }}</p>
            <p class="mt-1.5 text-2xl font-bold text-rose-600">{{ $kpis['open_reports'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Flagged Messages') }}</p>
            <p class="mt-1.5 text-2xl font-bold text-amber-600">{{ $kpis['flagged'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Reviewed Reports') }}</p>
            <p class="mt-1.5 text-2xl font-bold text-emerald-600">{{ $kpis['reviewed_reports'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Active Chat Threads') }}</p>
            <p class="mt-1.5 text-2xl font-bold text-slate-900">{{ $kpis['threads'] }}</p>
        </div>
    </div>

    {{-- Tabs & Search Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                wire:click="switchTab('reports')"
                class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $activeTab === 'reports' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                {{ __('Flagged Reports') }} ({{ $kpis['open_reports'] }})
            </button>
            <button
                type="button"
                wire:click="switchTab('threads')"
                class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $activeTab === 'threads' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                {{ __('Conversations') }}
            </button>
            <button
                type="button"
                wire:click="switchTab('logs')"
                class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $activeTab === 'logs' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                {{ __('Audit Trail') }}
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if ($activeTab === 'reports')
                <select wire:model.live="reportStatusFilter" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700">
                    <option value="open">{{ __('Open Reports') }}</option>
                    <option value="reviewed">{{ __('Reviewed') }}</option>
                    <option value="dismissed">{{ __('Dismissed') }}</option>
                    <option value="all">{{ __('All Reports') }}</option>
                </select>
            @elseif ($activeTab === 'threads')
                <select wire:model.live="threadStatusFilter" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700">
                    <option value="all">{{ __('All Statuses') }}</option>
                    <option value="flagged">{{ __('Flagged Only') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="closed">{{ __('Closed') }}</option>
                </select>
            @endif

            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Search participant, class, reason, or event...') }}"
                class="w-64 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
            />
        </div>
    </div>

    {{-- Read-Only Thread Transcript Inspector --}}
    @if ($selectedThread !== null)
        <div class="bg-white rounded-2xl border-2 border-indigo-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 bg-indigo-50/70 border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-indigo-700">{{ __('Read-Only Audit Transcript') }}</span>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $selectedThread->status->badgeClass() }}">
                            {{ $selectedThread->status->label() }}
                        </span>
                        @if ($selectedThread->trashed())
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-200 text-slate-700">
                                {{ __('Retention Archived') }}
                            </span>
                        @endif
                    </div>
                    <h2 class="mt-1 text-base font-bold text-slate-900">
                        {{ $selectedThread->teacher->name ?? __('Teacher') }}
                        ↔
                        {{ $selectedThread->isParentThread()
                            ? ($selectedThread->guardian->name ?? __('Parent'))
                            : ($selectedThread->student->full_name ?? __('Student')) }}
                    </h2>
                    <p class="text-xs text-slate-600">
                        {{ $selectedThread->schoolClass->title ?? __('Class') }}
                        @if ($selectedThread->student)
                            · {{ __('Student') }}: {{ $selectedThread->student->full_name }}
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    @if ($selectedThread->isActive())
                        <button
                            type="button"
                            wire:click="closeInspectedThread"
                            class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100 cursor-pointer"
                        >
                            {{ __('Close Thread') }}
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="closeInspection"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        {{ __('Close Viewer') }}
                    </button>
                </div>
            </div>

            <div class="p-5 space-y-3 max-h-[420px] overflow-y-auto bg-slate-50/40">
                @forelse ($selectedMessages as $msg)
                    @php
                        $downloadUrl = $msg->getAttachmentDownloadUrl();
                    @endphp
                    <div class="rounded-2xl border p-4 text-sm {{ $msg->isFlagged() ? 'border-rose-300 bg-rose-50/70' : 'border-slate-200 bg-white' }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-slate-900">{{ $msg->sender->name ?? __('User') }}</span>
                                <span class="text-[11px] font-mono text-slate-400">#{{ $msg->id }}</span>
                                @if ($msg->isFlagged())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                        🚩 {{ __('Flagged') }}
                                    </span>
                                @endif
                                @if ($msg->trashed())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600">
                                        {{ __('Soft-deleted') }}
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs font-mono text-slate-400">
                                {{ $msg->created_at?->format('Y-m-d H:i') }}
                            </span>
                        </div>

                        @if ($msg->body)
                            <div class="whitespace-pre-wrap break-words text-slate-800">{{ $msg->body }}</div>
                        @endif

                        @if ($msg->fileAsset !== null)
                            <div class="mt-2 rounded-xl bg-slate-100 px-3 py-2 text-xs flex items-center justify-between gap-3 text-slate-800">
                                <span class="truncate">📎 {{ $msg->fileAsset->original_name }}</span>
                                @if ($downloadUrl !== null)
                                    <a href="{{ $downloadUrl }}" target="_blank" class="font-bold text-brand-700 underline shrink-0">
                                        {{ __('Download Attachment') }}
                                    </a>
                                @endif
                            </div>
                        @endif

                        @if ($msg->reports->isNotEmpty())
                            <div class="mt-2.5 pt-2 border-t border-rose-200/70 space-y-1 text-xs">
                                @foreach ($msg->reports as $msgReport)
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-rose-900">
                                        <span>
                                            <strong>{{ __('Report by :name', ['name' => $msgReport->reporter->name ?? __('User')]) }}:</strong>
                                            {{ $msgReport->reason }}
                                        </span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $msgReport->status->badgeClass() }}">
                                            {{ $msgReport->status->label() }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="text-center text-sm text-slate-500 py-6">
                        {{ __('No messages stored in this conversation.') }}
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    {{-- Tab Content --}}
    @if ($activeTab === 'reports')
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">{{ __('Reported Message') }}</th>
                            <th class="px-4 py-3">{{ __('Reason & Reporter') }}</th>
                            <th class="px-4 py-3">{{ __('Status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($reports as $report)
                            @php
                                $repMsg = $report->message;
                                $repThread = $repMsg?->thread;
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3.5 max-w-sm">
                                    <div class="font-bold text-slate-900">
                                        {{ $repMsg?->sender?->name ?? __('Unknown sender') }}
                                        @if ($repThread !== null)
                                            <span class="text-xs font-normal text-indigo-700">· {{ $repThread->schoolClass->title ?? __('Class') }}</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-600 mt-1 line-clamp-2">
                                        {{ $repMsg?->body ?: ($repMsg?->fileAsset ? __('📎 File attachment') : __('(No message text)')) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 max-w-sm">
                                    <div class="text-xs font-semibold text-slate-900">{{ $report->reporter->name ?? __('Reporter') }}</div>
                                    <div class="text-xs text-slate-600 mt-0.5">{{ $report->reason }}</div>
                                    @if ($report->resolution_notes)
                                        <div class="text-[11px] text-emerald-700 mt-1">
                                            {{ __('Resolution') }}: {{ $report->resolution_notes }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $report->status->badgeClass() }}">
                                        {{ $report->status->label() }}
                                    </span>
                                    @if ($report->reviewer !== null)
                                        <div class="text-[11px] text-slate-400 mt-1">{{ $report->reviewer->name }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap space-x-2">
                                    @if ($repThread !== null)
                                        <button
                                            type="button"
                                            wire:click="inspectThread({{ $repThread->id }})"
                                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                        >
                                            {{ __('Inspect Thread') }}
                                        </button>
                                    @endif
                                    <button
                                        type="button"
                                        wire:click="openReviewModal({{ $report->id }})"
                                        class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                                    >
                                        {{ __('Review') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No chat reports match this filter.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($reports->hasPages())
                <div class="px-4 py-3 border-t border-slate-100">
                    {{ $reports->links() }}
                </div>
            @endif
        </div>
    @elseif ($activeTab === 'threads')
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">{{ __('Participants') }}</th>
                            <th class="px-4 py-3">{{ __('Class & Scope') }}</th>
                            <th class="px-4 py-3">{{ __('Messages') }}</th>
                            <th class="px-4 py-3">{{ __('Status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Audit') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($threads as $thread)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">
                                        {{ $thread->teacher->name ?? __('Teacher') }}
                                        ↔
                                        {{ $thread->isParentThread()
                                            ? ($thread->guardian->name ?? __('Parent'))
                                            : ($thread->student->full_name ?? __('Student')) }}
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        {{ $thread->isParentThread() ? __('Parent ↔ Teacher') : __('Student ↔ Lecturer') }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-xs text-slate-700">
                                    <div class="font-semibold">{{ $thread->schoolClass->title ?? __('Class') }}</div>
                                    @if ($thread->student)
                                        <div class="text-slate-500">{{ __('Student') }}: {{ $thread->student->full_name }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-xs">
                                    <span class="font-bold text-slate-900">{{ $thread->total_messages_count }}</span>
                                    @if ($thread->flagged_messages_count > 0)
                                        <span class="ml-1 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">
                                            🚩 {{ $thread->flagged_messages_count }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $thread->status->badgeClass() }}">
                                        {{ $thread->status->label() }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        wire:click="inspectThread({{ $thread->id }})"
                                        class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                                    >
                                        {{ __('Inspect Thread') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No private chat conversations found.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($threads->hasPages())
                <div class="px-4 py-3 border-t border-slate-100">
                    {{ $threads->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">{{ __('Timestamp') }}</th>
                            <th class="px-4 py-3">{{ __('Event') }}</th>
                            <th class="px-4 py-3">{{ __('Actor') }}</th>
                            <th class="px-4 py-3">{{ __('Description') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($auditLogs as $log)
                            <tr>
                                <td class="px-4 py-3 text-xs font-mono text-slate-500 whitespace-nowrap">
                                    {{ $log->created_at?->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-xs font-mono">
                                        {{ $log->event }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs font-semibold text-slate-900">
                                    {{ $log->causer->name ?? __('System') }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">
                                    {{ $log->description }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No chat audit trail entries recorded yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($auditLogs->hasPages())
                <div class="px-4 py-3 border-t border-slate-100">
                    {{ $auditLogs->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- Report Review Decision Modal --}}
    @if ($showReviewModal && $reviewingReport !== null)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('Review Chat Report') }}</h3>
                        <p class="text-xs text-slate-500">{{ __('Record decision and optional thread moderation action.') }}</p>
                    </div>
                    <button type="button" wire:click="closeReviewModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                @if ($errorMessage !== '')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800">
                        {{ $errorMessage }}
                    </div>
                @endif

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs space-y-1.5">
                    <div class="font-bold text-slate-900">
                        {{ __('Reported by') }}: {{ $reviewingReport->reporter->name ?? __('User') }}
                    </div>
                    <div class="text-rose-800">{{ __('Reason') }}: {{ $reviewingReport->reason }}</div>
                    @if ($reviewingReport->message !== null)
                        <div class="pt-1 border-t border-slate-200 text-slate-700">
                            <strong>{{ $reviewingReport->message->sender->name ?? __('Sender') }}:</strong>
                            {{ $reviewingReport->message->body ?: __('📎 File attachment') }}
                        </div>
                    @endif
                </div>

                <form wire:submit.prevent="submitReview" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Decision') }}</label>
                        <select wire:model.live="reviewDecision" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="reviewed">{{ __('Reviewed (Upheld)') }}</option>
                            <option value="dismissed">{{ __('Dismissed') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Resolution Notes') }}</label>
                        <textarea
                            wire:model="reviewNotes"
                            rows="3"
                            placeholder="{{ __('Optional notes describing investigation findings or follow-up...') }}"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        ></textarea>
                    </div>

                    <div class="space-y-2">
                        @if ($reviewDecision === 'dismissed')
                            <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="reviewClearFlag" class="rounded border-slate-300 text-brand-600" />
                                <span>{{ __('Clear flag from the message (if no other open reports exist)') }}</span>
                            </label>
                        @endif
                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="reviewCloseThread" class="rounded border-slate-300 text-brand-600" />
                            <span>{{ __('Also close the parent conversation thread') }}</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            wire:click="closeReviewModal"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                        >
                            {{ __('Save Decision') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
