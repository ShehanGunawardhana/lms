<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Attendance & Scan Security Logs (§7.4, §14)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Monitor every QR scan attempt, check-in metric, and gate rejection log across stations.') }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            @hasanyrole('super_admin|admin|attendance_marshal|teacher')
                <a href="{{ route('admin.attendance.reports') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 inline-flex items-center gap-1.5 transition-all">
                    <span>{{ __('Reports & Alerts (§13)') }}</span>
                </a>
            @endhasanyrole
            @hasanyrole('super_admin|admin')
                <a href="{{ route('admin.attendance.manual') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/60 dark:hover:bg-indigo-900 border border-indigo-200 dark:border-indigo-800 inline-flex items-center gap-1.5 transition-all">
                    <span>{{ __('Manual Attendance (§7.4)') }}</span>
                </a>
            @endhasanyrole
            <a href="{{ route('station.attendance') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-md shadow-emerald-500/20 inline-flex items-center gap-1.5 transition-all">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z"/>
                </svg>
                <span>{{ __('Launch Live Scanner Kiosk') }}</span>
            </a>
        </div>
    </div>

    <!-- Today Metrics -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Present Today') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $presentTodayCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('On-time check-ins') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-amber-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Late Arrivals') }}</p>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $lateTodayCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('After late cutoff window') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-purple-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Sessions Scheduled Today') }}</p>
            <p class="text-2xl font-black text-purple-600 dark:text-purple-400 mt-1">{{ $activeSessionsTodayCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Active classes today') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-rose-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Rejected / Blocked Scans') }}</p>
            <p class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ $blockedTodayCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Revoked, unknown, or unpaid') }}</p>
        </x-card>
    </div>

    <!-- Attendance Analytics Charts (Chart.js) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-chart
            id="attendance-scan-results"
            type="bar"
            :title="__('Gate Scan Results Distribution')"
            :subtitle="__('Marked, duplicate, outside-window, and blocked attempts for selected date')"
            :labels="$charts['scan_results']['labels']"
            :datasets="$charts['scan_results']['datasets']"
        />

        <x-chart
            id="attendance-status-mix"
            type="doughnut"
            :title="__('Session Attendance Mix')"
            :subtitle="__('Present, late, and absent status breakdown')"
            :labels="$charts['status_mix']['labels']"
            :datasets="$charts['status_mix']['datasets']"
        />
    </div>

    <!-- Filters Bar -->
    <x-card>
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
            <div class="flex-1 max-w-md relative">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Search by student, ID code, station, IP address, or notes...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white pl-9 pr-3 py-2.5 focus:ring-brand-500"
                />
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select wire:model.live="resultFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="all">{{ __('All Scan Results') }}</option>
                    @foreach ($scanResultCases as $case)
                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                    @endforeach
                </select>

                <select wire:model.live="sessionFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 max-w-[220px]">
                    <option value="">{{ __('All Sessions') }}</option>
                    @foreach ($todaySessions as $sess)
                        <option value="{{ $sess->id }}">{{ $sess->schoolClass?->title ?? $sess->title }} ({{ substr((string) $sess->starts_at, 0, 5) }})</option>
                    @endforeach
                </select>

                <input type="date" wire:model.live="dateFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />

                <button type="button" wire:click="resetFilters" class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors">
                    {{ __('Reset') }}
                </button>
            </div>
        </div>
    </x-card>

    <!-- Scan Logs Table -->
    <x-card :title="__('Complete Scan Attempt Ledger (scan_logs)')">
        <div class="overflow-x-auto -mx-6">
            <table class="w-full text-left border-collapse min-w-[920px] text-xs">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                        <th class="py-3 px-6">{{ __('Timestamp') }}</th>
                        <th class="py-3 px-4">{{ __('Student / Card') }}</th>
                        <th class="py-3 px-4">{{ __('Session / Class') }}</th>
                        <th class="py-3 px-4">{{ __('Station & Operator') }}</th>
                        <th class="py-3 px-4">{{ __('Diagnostics / Notes') }}</th>
                        <th class="py-3 px-6 text-right">{{ __('Result') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                    @forelse ($scanLogs as $log)
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="py-3.5 px-6 font-mono text-[11px] text-slate-500">
                                {{ $log->created_at?->setTimezone($timezone)->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if ($log->student)
                                    <a href="{{ route('students.profile', $log->student_id) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600 dark:hover:text-brand-400 block">
                                        {{ $log->student->full_name }}
                                    </a>
                                    <span class="font-mono text-[10px] text-slate-400">
                                        {{ $log->student->student_code }}
                                        @if ($log->token)
                                            &bull; v{{ $log->token->version }}
                                        @endif
                                    </span>
                                @else
                                    <span class="font-semibold text-rose-600 dark:text-rose-400">{{ __('Unrecognized Token') }}</span>
                                    @if ($log->raw_payload_hash)
                                        <span class="font-mono text-[10px] text-slate-400 block">{{ substr($log->raw_payload_hash, 0, 12) }}...</span>
                                    @endif
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                @if ($log->session)
                                    <span class="font-semibold text-slate-900 dark:text-white block">{{ $log->session->schoolClass?->title ?? $log->session->title }}</span>
                                    <span class="text-[10px] font-mono text-slate-400">{{ substr((string) $log->session->starts_at, 0, 5) }} - {{ substr((string) $log->session->ends_at, 0, 5) }}</span>
                                @else
                                    <span class="text-slate-400 italic">{{ __('N/A') }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="font-mono text-[11px] text-slate-700 dark:text-slate-300 block">{{ $log->station }}</span>
                                <span class="text-[10px] text-slate-400">
                                    {{ $log->scannedBy?->name ?? __('System') }}
                                    @if ($log->ip_address)
                                        &bull; {{ $log->ip_address }}
                                    @endif
                                </span>
                            </td>
                            <td class="py-3.5 px-4 max-w-xs">
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2">{{ $log->notes ?: '—' }}</span>
                            </td>
                            <td class="py-3.5 px-6 text-right">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $log->result->badgeClasses() }}">
                                    {{ $log->result->label() }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-slate-400">
                                {{ __('No scan log records found for the selected filters.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pt-4 border-t border-slate-100 dark:border-slate-800">
            {{ $scanLogs->links() }}
        </div>
    </x-card>
</div>
