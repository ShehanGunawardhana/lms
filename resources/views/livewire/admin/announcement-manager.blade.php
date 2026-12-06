<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Manage Announcements') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Broadcast notices to everyone in the institution, a specific class, or a group/batch (§12).') }}
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700 transition cursor-pointer"
        >
            + {{ __('New Announcement') }}
        </button>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['all' => __('All'), 'everyone' => __('Everyone'), 'class' => __('Class'), 'group' => __('Group')] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('scopeFilter', '{{ $key }}')"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $scopeFilter === $key ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search announcement title or message...') }}"
            class="w-64 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
        />
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="divide-y divide-slate-100">
            @forelse ($announcements as $item)
                <div class="p-5 flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 hover:bg-slate-50/50">
                    <div class="space-y-1.5 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($item->is_pinned)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                    📌 {{ __('Pinned') }}
                                </span>
                            @endif
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $item->scope->badgeClass() }}">
                                {{ $item->audienceLabel() }}
                            </span>
                            @if ($item->sent_at !== null)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700">
                                    ✓ {{ __('Sent to :count user(s)', ['count' => $item->recipients_count]) }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700">
                                    🕒 {{ __('Scheduled: :date', ['date' => $item->publish_at?->format('M j, Y H:i') ?? 'Pending']) }}
                                </span>
                            @endif
                        </div>

                        <h2 class="text-base font-bold text-slate-900">{{ $item->title }}</h2>
                        <p class="text-sm text-slate-600 whitespace-pre-wrap">{{ $item->body }}</p>

                        <div class="text-xs text-slate-400">
                            {{ __('By :author · :date', [
                                'author' => $item->creator->name ?? __('Staff'),
                                'date' => ($item->publish_at ?? $item->created_at)?->format('M j, Y • g:i A') ?? '',
                            ]) }}
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        @if ($item->sent_at === null)
                            <button
                                type="button"
                                wire:click="dispatchNow({{ $item->id }})"
                                class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 cursor-pointer"
                            >
                                {{ __('Publish & Send Now') }}
                            </button>
                        @endif
                        <button
                            type="button"
                            wire:click="togglePin({{ $item->id }})"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            {{ $item->is_pinned ? __('Unpin') : __('Pin') }}
                        </button>
                        <button
                            type="button"
                            wire:click="deleteAnnouncement({{ $item->id }})"
                            class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                        >
                            {{ __('Delete') }}
                        </button>
                    </div>
                </div>
            @empty
                <div class="p-10 text-center text-sm text-slate-500">
                    {{ __('No announcements created yet.') }}
                </div>
            @endforelse
        </div>

        @if ($announcements->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $announcements->links() }}
            </div>
        @endif
    </div>

    {{-- Create Announcement Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-xl w-full p-6 space-y-4 shadow-xl max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('New Announcement') }}</h3>
                        <p class="text-xs text-slate-500">{{ __('Recipients receive portal and channel notifications according to preferences.') }}</p>
                    </div>
                    <button type="button" wire:click="closeCreateModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                @if ($errorMessage !== '')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-medium text-rose-800">
                        {{ $errorMessage }}
                    </div>
                @endif

                <form wire:submit.prevent="createAnnouncement" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Audience Scope') }}</label>
                        <select wire:model.live="scope" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @if ($isAdmin)
                                <option value="everyone">{{ __('Everyone (Whole Institution)') }}</option>
                            @endif
                            <option value="class">{{ __('Specific Class') }}</option>
                            @if ($isAdmin)
                                <option value="group">{{ __('Group / Batch') }}</option>
                            @endif
                        </select>
                    </div>

                    @if ($scope === 'class')
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Select Class') }}</label>
                            <select wire:model="classId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                                <option value="">{{ __('-- Choose a class --') }}</option>
                                @foreach ($classes as $cls)
                                    <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($scope === 'group')
                        <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                            <div class="flex gap-4 text-xs font-semibold text-slate-700">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" wire:model.live="groupMode" value="batch" />
                                    <span>{{ __('Academic Batch / Group') }}</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" wire:model.live="groupMode" value="named" />
                                    <span>{{ __('Portal Audience Group') }}</span>
                                </label>
                            </div>

                            @if ($groupMode === 'batch')
                                <select wire:model="batchId" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <option value="">{{ __('-- Choose a batch / group --') }}</option>
                                    @foreach ($batches as $batch)
                                        <option value="{{ $batch->id }}">{{ $batch->name }}</option>
                                    @endforeach
                                </select>
                            @else
                                <select wire:model="targetGroup" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <option value="">{{ __('-- Choose an audience group --') }}</option>
                                    @foreach ($namedGroups as $gKey => $gLabel)
                                        <option value="{{ $gKey }}">{{ $gLabel }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Title') }}</label>
                        <input
                            type="text"
                            wire:model="title"
                            required
                            placeholder="{{ __('e.g., Holiday Notice / Practical Lab Schedule') }}"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        />
                        @error('title') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Message') }}</label>
                        <textarea
                            wire:model="body"
                            rows="4"
                            required
                            placeholder="{{ __('Write the full announcement details...') }}"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        ></textarea>
                        @error('body') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Schedule Publish Time (optional)') }}</label>
                            <input
                                type="datetime-local"
                                wire:model="publishAt"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            />
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 pt-4 cursor-pointer">
                            <input type="checkbox" wire:model="isPinned" class="rounded border-slate-300 text-brand-600" />
                            <span>{{ __('Pin announcement to top') }}</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            wire:click="closeCreateModal"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-brand-600 px-5 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                        >
                            {{ __('Publish Announcement') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
