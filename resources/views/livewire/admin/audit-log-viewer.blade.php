<div class="space-y-6">
    <!-- Header & Export Controls -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h2 class="text-xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Audit Trail & Activity Log') }}</h2>
                <x-badge variant="brand" :dot="true">{{ __('Tamper-Evident') }}</x-badge>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Immutable security record of sensitive decisions, approvals, extensions, reprints, payments, role changes, and chat audits.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="exportCsv"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                {{ __('Export CSV') }}
            </button>
            <button
                type="button"
                wire:click="exportXlsx"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                {{ __('Export XLSX') }}
            </button>
            <button
                type="button"
                wire:click="exportPdf"
                class="px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors cursor-pointer shadow-sm"
            >
                {{ __('Export PDF') }}
            </button>
        </div>
    </div>

    <!-- Summary KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Matching Entries') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">
                {{ number_format($totalMatching) }}
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Distinct Actors') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-brand-600 dark:text-brand-400">
                {{ number_format($distinctActorsCount) }}
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Last 24 Hours') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                {{ number_format($last24HoursCount) }}
            </div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Action, keyword, actor, metadata...') }}"
                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm"
                >
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Category') }}</label>
                <select wire:model.live="categoryFilter" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                    <option value="">{{ __('All Categories') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}">{{ ucfirst($category) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Specific Event') }}</label>
                <select wire:model.live="eventFilter" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                    <option value="">{{ __('All Events') }}</option>
                    @foreach ($events as $event)
                        <option value="{{ $event }}">{{ $event }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Actor / User') }}</label>
                <select wire:model.live="actorFilter" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                    <option value="">{{ __('All Actors') }}</option>
                    <option value="system">{{ __('System / Automated') }}</option>
                    @foreach ($actors as $actor)
                        <option value="{{ $actor->id }}">{{ $actor->name }} ({{ $actor->email }})</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end pt-2 border-t border-slate-100 dark:border-slate-800">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Target Resource') }}</label>
                <select wire:model.live="subjectTypeFilter" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                    <option value="">{{ __('All Resources') }}</option>
                    @foreach ($subjectTypes as $fqcn => $label)
                        <option value="{{ $fqcn }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('From Date (:tz)', ['tz' => $timezone]) }}</label>
                <input type="date" wire:model.live="fromDate" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('To Date (:tz)', ['tz' => $timezone]) }}</label>
                <input type="date" wire:model.live="toDate" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
            </div>

            <div class="flex justify-end">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors cursor-pointer"
                >
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Audit Logs Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        @if ($logs->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Timestamp') }}</th>
                            <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Event') }}</th>
                            <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('User / Actor') }}</th>
                            <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Description') }}</th>
                            <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Target') }}</th>
                            <th class="px-4 py-3 text-right font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Details') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($logs as $log)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                <td class="px-4 py-3 text-slate-500 dark:text-slate-400 font-mono whitespace-nowrap">
                                    {{ $log->created_at?->copy()->setTimezone($timezone)->format('M j, Y H:i:s') }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                                        {{ $log->event ?? 'action' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-900 dark:text-white font-semibold whitespace-nowrap">
                                    {{ $log->causer?->name ?? __('System') }}
                                </td>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                    {{ $log->description }}
                                </td>
                                <td class="px-4 py-3 text-slate-500 dark:text-slate-400 font-mono whitespace-nowrap">
                                    @if ($log->subject_type)
                                        {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                                    @else
                                        <span class="text-slate-400">&mdash;</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        wire:click="inspectLog({{ $log->id }})"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold text-brand-600 dark:text-brand-400 hover:bg-brand-50 dark:hover:bg-brand-950/40 cursor-pointer"
                                    >
                                        {{ __('Inspect') }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                {{ $logs->links() }}
            </div>
        @else
            <div class="p-8">
                <x-empty-state
                    title="{{ __('No audit entries found') }}"
                    description="{{ __('No activity logs match your filter criteria or no actions have occurred yet.') }}"
                />
            </div>
        @endif
    </div>

    <!-- Audit Entry Property Inspector Modal -->
    @if ($showInspectorModal && $selectedLog !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('Audit Entry #:id Details', ['id' => $selectedLog->id]) }}
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            {{ $selectedLog->event ?? 'action' }} &middot; {{ $selectedLog->created_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s') }} ({{ $timezone }})
                        </p>
                    </div>
                    <button type="button" wire:click="closeInspector" class="text-xs font-semibold text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                        {{ __('Close') }}
                    </button>
                </div>

                <div class="p-5 space-y-4 max-h-[70vh] overflow-y-auto text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="bg-slate-50 dark:bg-slate-800/60 rounded-xl p-3">
                            <div class="font-bold text-slate-500 dark:text-slate-400 uppercase text-[10px]">{{ __('Actor') }}</div>
                            <div class="mt-1 font-semibold text-slate-900 dark:text-white">
                                {{ $selectedLog->causer?->name ?? __('System / Automated') }}
                            </div>
                        </div>
                        <div class="bg-slate-50 dark:bg-slate-800/60 rounded-xl p-3">
                            <div class="font-bold text-slate-500 dark:text-slate-400 uppercase text-[10px]">{{ __('Target Subject') }}</div>
                            <div class="mt-1 font-mono text-slate-900 dark:text-white">
                                {{ $selectedLog->subject_type ? class_basename($selectedLog->subject_type).' #'.$selectedLog->subject_id : '—' }}
                            </div>
                        </div>
                    </div>

                    <div class="bg-slate-50 dark:bg-slate-800/60 rounded-xl p-3">
                        <div class="font-bold text-slate-500 dark:text-slate-400 uppercase text-[10px]">{{ __('Description') }}</div>
                        <div class="mt-1 text-slate-800 dark:text-slate-200">{{ $selectedLog->description }}</div>
                    </div>

                    <div class="bg-slate-50 dark:bg-slate-800/60 rounded-xl p-3">
                        <div class="font-bold text-slate-500 dark:text-slate-400 uppercase text-[10px] mb-2">{{ __('Recorded Properties & Metadata') }}</div>
                        @php
                            $props = $selectedLog->properties ? $selectedLog->properties->toArray() : [];
                        @endphp
                        @if ($props !== [])
                            <pre class="text-[11px] font-mono text-slate-700 dark:text-slate-300 whitespace-pre-wrap break-all">{{ json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                        @else
                            <div class="text-slate-500 dark:text-slate-400">{{ __('No extra metadata recorded.') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
