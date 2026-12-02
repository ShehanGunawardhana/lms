<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Unpaid Students & Fee Reminders (§7.5)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Identify students with outstanding or rejected monthly fees (accounting for free cards & discounts) and dispatch fee due reminders.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('finance.payments') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                &larr; {{ __('Verification Queue') }}
            </a>
            <button
                type="button"
                wire:click="sendBulkReminders"
                wire:loading.attr="disabled"
                class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-500 shadow-sm shadow-rose-500/20 inline-flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-60"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/>
                </svg>
                <span>{{ __('Send Fee Reminders (:count)', ['count' => $summary['due_count']]) }}</span>
            </button>
        </div>
    </div>

    <!-- Flash Banners -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    @if (session('info'))
        <div class="p-4 rounded-2xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 text-xs font-semibold text-sky-800 dark:text-sky-300 flex items-center justify-between">
            <span>{{ session('info') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-sky-500 hover:text-sky-700">&times;</button>
        </div>
    @endif

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="border-l-4 border-l-rose-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Due Enrollments') }}</p>
            <p class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ $summary['due_count'] }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':unpaid unpaid, :rejected rejected', ['unpaid' => $summary['unpaid_count'], 'rejected' => $summary['rejected_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Outstanding Amount') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ number_format((float) $summary['due_amount'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ $report['month_label'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-red-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Rejected Slips') }}</p>
            <p class="text-2xl font-black text-red-600 dark:text-red-400 mt-1">{{ $summary['rejected_count'] }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Awaiting corrected slip') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-amber-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Pending Verification') }}</p>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $summary['pending_count'] }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Slips awaiting review') }}</p>
        </x-card>
    </div>

    <!-- Filters Bar -->
    <x-card>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Billing Month') }}</label>
                <input type="month" wire:model.live="month" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="classId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="">{{ __('All Fee Classes') }}</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Status Scope') }}</label>
                <select wire:model.live="statusFilter" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="all_due">{{ __('Unpaid & Rejected') }}</option>
                    <option value="unpaid">{{ __('Unpaid Only') }}</option>
                    <option value="rejected">{{ __('Rejected Slips Only') }}</option>
                    <option value="pending">{{ __('Pending Verification') }}</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search Student') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Student name or code...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>

            <div>
                <button type="button" wire:click="resetFilters" class="w-full px-3 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>
    </x-card>

    <!-- Unpaid Slots Table -->
    <x-card :title="__('Unpaid Enrollments Ledger — :month', ['month' => $report['month_label']])">
        <div class="overflow-x-auto -mx-6">
            <table class="w-full text-left border-collapse min-w-[920px] text-xs">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                        <th class="py-3 px-6">{{ __('Student') }}</th>
                        <th class="py-3 px-4">{{ __('Class') }}</th>
                        <th class="py-3 px-4">{{ __('Payable Fee') }}</th>
                        <th class="py-3 px-4">{{ __('Status') }}</th>
                        <th class="py-3 px-4">{{ __('Grace Deadline') }}</th>
                        <th class="py-3 px-4">{{ __('Last Reminder') }}</th>
                        <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse ($slots as $slot)
                        @php
                            /** @var \App\Models\Student $st */
                            $st = $slot['student'];
                            /** @var \App\Models\SchoolClass $cls */
                            $cls = $slot['school_class'];
                            /** @var \App\Enums\PaymentStatus $stStatus */
                            $stStatus = $slot['status'];
                            $calc = $slot['calculation'];
                            /** @var \App\Models\FeeReminderLog|null $lastRem */
                            $lastRem = $slot['last_reminder'];
                        @endphp
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                            <td class="py-3.5 px-6">
                                <a href="{{ route('students.profile', $st) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600">
                                    {{ $st->full_name }}
                                </a>
                                <p class="font-mono text-[10px] text-slate-400">{{ $st->student_code }}</p>
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-800 dark:text-slate-200">{{ $cls->title }}</td>
                            <td class="py-3.5 px-4">
                                <p class="font-mono font-bold text-slate-900 dark:text-white">{{ number_format((float) $calc['net_amount'], 2) }}</p>
                                @if ($calc['discount_total'] > 0)
                                    <p class="text-[10px] text-emerald-600 dark:text-emerald-400">{{ __('Concession Applied (-:disc)', ['disc' => number_format((float) $calc['discount_total'], 2)]) }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $stStatus->badgeClass() }}">
                                    {{ $stStatus->label() }}
                                </span>
                                @if ($stStatus === \App\Enums\PaymentStatus::Rejected && $slot['latest_payment'])
                                    <p class="text-[10px] text-rose-600 dark:text-rose-400 mt-0.5 max-w-[180px] truncate">{{ $slot['latest_payment']->reject_reason }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">
                                {{ $calc['grace_ends_on']->format('Y-m-d') }}
                                <span class="block text-[10px] {{ $calc['is_within_grace'] ? 'text-emerald-600' : 'text-rose-500 font-bold' }}">
                                    {{ $calc['is_within_grace'] ? __('In Grace Window') : __('Past Grace Cutoff') }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">
                                @if ($lastRem)
                                    <p class="text-[11px] font-semibold text-slate-700 dark:text-slate-300">{{ $lastRem->sent_at->format('M d H:i') }}</p>
                                    <p class="text-[10px] text-slate-400">{{ $lastRem->recipients_count }} {{ __('recipient(s)') }}</p>
                                @else
                                    <span class="text-slate-400">{{ __('Not notified') }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-6 text-right space-x-2 whitespace-nowrap">
                                @if (in_array($stStatus, [\App\Enums\PaymentStatus::Unpaid, \App\Enums\PaymentStatus::Rejected], true))
                                    <button
                                        type="button"
                                        wire:click="notifySlot({{ $st->id }}, {{ $cls->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors cursor-pointer"
                                    >
                                        {{ __('Notify') }}
                                    </button>
                                @endif
                                <a href="{{ route('students.profile', $st) }}?tab=history" class="text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-brand-600">
                                    {{ __('Profile') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400">
                                {{ __('No unpaid or due enrollments found for the selected filters.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
