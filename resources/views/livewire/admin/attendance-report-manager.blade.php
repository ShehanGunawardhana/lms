<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Attendance Reports & Parent Alerts (§7.4, §13)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Analyze attendance trends by class, student, and date; export CSV/XLSX/PDF reports and dispatch parent absence alerts.') }}
                @if ($isTeacherScoped)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-300 ml-1">
                        {{ __('Teacher Class Scope') }}
                    </span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('attendance.dashboard') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                &larr; {{ __('Scan Logs & Check-ins') }}
            </a>

            @hasanyrole('super_admin|admin')
                <a href="{{ route('admin.attendance.manual') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/60 dark:hover:bg-indigo-900 border border-indigo-200 dark:border-indigo-800 transition-colors">
                    {{ __('Manual Attendance') }}
                </a>
            @endhasanyrole

            <button
                type="button"
                wire:click="sendAbsenceNotifications"
                wire:loading.attr="disabled"
                class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-sm shadow-rose-500/20 inline-flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-60"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/>
                </svg>
                <span>{{ __('Notify Parents of Absences') }}</span>
                @if (($summary['unnotified_absences'] ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-white/20 text-[10px] font-black">
                        {{ $summary['unnotified_absences'] }}
                    </span>
                @endif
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

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <x-card class="border-l-4 border-l-slate-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Total Records') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $summary['total_records'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Present') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $summary['present'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-amber-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Late') }}</p>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $summary['late'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-rose-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Absent') }}</p>
            <p class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ $summary['absent'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-indigo-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Excused') }}</p>
            <p class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">{{ $summary['excused'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Attendance Rate') }}</p>
            <p class="text-2xl font-black text-brand-600 dark:text-brand-400 mt-1">{{ number_format($summary['attendance_rate'], 1) }}%</p>
        </x-card>
    </div>

    <!-- Report View Tabs & Export Bar -->
    <x-card>
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4 mb-4">
            <!-- Mode Tabs -->
            <div class="inline-flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl">
                <button
                    type="button"
                    wire:click="setReportMode('class')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'class' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('By Class') }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('student')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'student' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('By Student') }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('date')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'date' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('By Date & Logs') }}
                </button>
            </div>

            <!-- Export Buttons (§13 CSV / XLSX / PDF) -->
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-bold uppercase text-slate-400 mr-1">{{ __('Export (§13):') }}</span>
                <button
                    type="button"
                    wire:click="exportCsv"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors cursor-pointer"
                >
                    CSV
                </button>
                <button
                    type="button"
                    wire:click="exportXlsx"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 transition-colors cursor-pointer"
                >
                    XLSX
                </button>
                <button
                    type="button"
                    wire:click="exportPdf"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/60 dark:hover:bg-rose-900 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 transition-colors cursor-pointer"
                >
                    PDF
                </button>
            </div>
        </div>

        <!-- Filters Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('From Date') }}</label>
                <input type="date" wire:model.live="fromDate" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('To Date') }}</label>
                <input type="date" wire:model.live="toDate" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="classId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="">{{ __('All Classes') }}</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Status Filter') }}</label>
                <select wire:model.live="statusFilter" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="all">{{ __('All Statuses') }}</option>
                    @foreach ($statusCases as $case)
                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Class, student, or ID...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>

            <div class="flex items-center gap-2">
                <button type="button" wire:click="resetFilters" class="w-full px-3 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>

        @if ($focusedStudent)
            <div class="mt-3 p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 border border-indigo-200 dark:border-indigo-800 flex items-center justify-between text-xs">
                <span class="font-semibold text-indigo-800 dark:text-indigo-200">
                    {{ __('Filtered by student:') }} <strong>{{ $focusedStudent->full_name }}</strong> ({{ $focusedStudent->student_code }})
                </span>
                <button type="button" wire:click="clearStudentFocus" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 cursor-pointer">
                    {{ __('Clear Student Filter') }}
                </button>
            </div>
        @endif
    </x-card>

    <!-- Report Content Area -->
    @if ($reportMode === 'class')
        <x-card :title="__('Class Attendance Summary')">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[820px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Class & Subject') }}</th>
                            <th class="py-3 px-4">{{ __('Teacher') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Sessions') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Enrolled') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Present') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Late') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Absent') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Excused') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Rate') }}</th>
                            <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @forelse ($classRows as $row)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-6">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $row['class_title'] }}</p>
                                    <p class="text-[11px] text-slate-400">{{ $row['subject'] }}</p>
                                </td>
                                <td class="py-3.5 px-4 text-slate-700 dark:text-slate-300">{{ $row['teacher_name'] }}</td>
                                <td class="py-3.5 px-4 text-center font-semibold text-slate-700 dark:text-slate-300">{{ $row['sessions_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-semibold text-slate-700 dark:text-slate-300">{{ $row['enrolled_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-emerald-600 dark:text-emerald-400">{{ $row['present_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-amber-600 dark:text-amber-400">{{ $row['late_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-rose-600 dark:text-rose-400">{{ $row['absent_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-indigo-600 dark:text-indigo-400">{{ $row['excused_count'] }}</td>
                                <td class="py-3.5 px-4 text-right">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-black {{ $row['attendance_rate'] >= 80 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : ($row['attendance_rate'] >= 60 ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300') }}">
                                        {{ number_format((float) $row['attendance_rate'], 1) }}%
                                    </span>
                                </td>
                                <td class="py-3.5 px-6 text-right">
                                    <button type="button" wire:click="inspectClassLogs({{ $row['class_id'] }})" class="text-xs font-bold text-brand-600 hover:text-brand-500 cursor-pointer">
                                        {{ __('View Logs') }} &rarr;
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-10 text-center text-slate-400">
                                    {{ __('No classes found matching your filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @elseif ($reportMode === 'student')
        <x-card :title="__('Student Attendance Summary')">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[820px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Student') }}</th>
                            <th class="py-3 px-4">{{ __('Classes') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Present') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Late') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Absent') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Excused') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Total Marked') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Rate') }}</th>
                            <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @forelse ($studentRows as $row)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-6">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $row['full_name'] }}</p>
                                    <p class="text-[11px] text-slate-400">{{ $row['student_code'] }} &middot; {{ $row['status'] }}</p>
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300 max-w-[220px] truncate">{{ $row['classes_summary'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-emerald-600 dark:text-emerald-400">{{ $row['present_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-amber-600 dark:text-amber-400">{{ $row['late_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-rose-600 dark:text-rose-400">{{ $row['absent_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-indigo-600 dark:text-indigo-400">{{ $row['excused_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-semibold text-slate-700 dark:text-slate-300">{{ $row['total_records'] }}</td>
                                <td class="py-3.5 px-4 text-right">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-black {{ $row['attendance_rate'] >= 80 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : ($row['attendance_rate'] >= 60 ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300') }}">
                                        {{ number_format((float) $row['attendance_rate'], 1) }}%
                                    </span>
                                </td>
                                <td class="py-3.5 px-6 text-right">
                                    <button type="button" wire:click="inspectStudentLogs({{ $row['student_id'] }})" class="text-xs font-bold text-brand-600 hover:text-brand-500 cursor-pointer">
                                        {{ __('Inspect Dates') }} &rarr;
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-slate-400">
                                    {{ __('No student attendance records match your filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @else
        <x-card :title="__('Daily Attendance Ledger by Date')">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[900px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Session Date & Time') }}</th>
                            <th class="py-3 px-4">{{ __('Class') }}</th>
                            <th class="py-3 px-4">{{ __('Student') }}</th>
                            <th class="py-3 px-4">{{ __('Status') }}</th>
                            <th class="py-3 px-4">{{ __('Method & Notes') }}</th>
                            <th class="py-3 px-4">{{ __('Parent Alert') }}</th>
                            <th class="py-3 px-6">{{ __('Recorded At / By') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @if ($dateLogs && $dateLogs->count() > 0)
                            @foreach ($dateLogs as $record)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                    <td class="py-3.5 px-6">
                                        <p class="font-bold text-slate-900 dark:text-white">{{ $record->session?->date?->format('Y-m-d') ?? '—' }}</p>
                                        @if ($record->session)
                                            <p class="text-[11px] text-slate-400">{{ substr((string) $record->session->starts_at, 0, 5) }} - {{ substr((string) $record->session->ends_at, 0, 5) }}</p>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 font-semibold text-slate-800 dark:text-slate-200">
                                        {{ $record->session?->schoolClass?->title ?? '—' }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <p class="font-bold text-slate-900 dark:text-white">{{ $record->student?->full_name ?? '—' }}</p>
                                        <p class="text-[11px] text-slate-400">{{ $record->student?->student_code ?? '' }}</p>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold
                                            @if ($record->status === \App\Enums\AttendanceStatus::Present) bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300
                                            @elseif ($record->status === \App\Enums\AttendanceStatus::Late) bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300
                                            @elseif ($record->status === \App\Enums\AttendanceStatus::Absent) bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300
                                            @else bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300
                                            @endif">
                                            {{ $record->status->label() }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <p class="font-semibold text-slate-700 dark:text-slate-300">{{ $record->method->label() }}</p>
                                        @if (! empty($record->manual_reason))
                                            <p class="text-[11px] text-slate-400 truncate max-w-[200px]" title="{{ $record->manual_reason }}">{{ $record->manual_reason }}</p>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4">
                                        @if ($record->absence_notified_at)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">
                                                {{ __('Sent') }} {{ $record->absence_notified_at->format('M d H:i') }}
                                            </span>
                                        @elseif ($record->status === \App\Enums\AttendanceStatus::Absent)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300">
                                                {{ __('Pending Alert') }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-6 text-slate-500 dark:text-slate-400">
                                        <p>{{ $record->scanned_at?->format('Y-m-d H:i') ?? '—' }}</p>
                                        @if ($record->scannedBy)
                                            <p class="text-[11px]">{{ $record->scannedBy->name }}</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="7" class="py-10 text-center text-slate-400">
                                    {{ __('No detailed attendance logs match your selected criteria.') }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if ($dateLogs)
                <div class="mt-4">
                    {{ $dateLogs->links() }}
                </div>
            @endif
        </x-card>
    @endif
</div>
