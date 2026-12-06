<div class="space-y-6">
    <!-- Header & Export Actions -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                {{ __('Reports & Exports Center') }}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Generate filtered attendance, fee collection, print activity, assignment, quiz, and free-card reports in CSV, XLSX, and PDF.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="exportCsv"
                class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                <span>{{ __('Export CSV') }}</span>
            </button>
            <button
                type="button"
                wire:click="exportXlsx"
                class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                <span>{{ __('Export XLSX') }}</span>
            </button>
            <button
                type="button"
                wire:click="exportPdf"
                class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors cursor-pointer shadow-sm"
            >
                <span>{{ __('Export PDF') }}</span>
            </button>
        </div>
    </div>

    <!-- Report Switcher Tabs (§13) -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-2 flex flex-wrap gap-2">
        @php
            $tabs = [
                'assignments' => __('Assignment Completion'),
                'quizzes' => __('Quiz Results & Difficulty'),
                'free_cards' => __('Free-Card List'),
                'attendance' => __('Attendance Summary'),
                'fees' => __('Monthly Fee Collection'),
                'printing' => __('Daily Print Activity'),
            ];
        @endphp

        @foreach ($tabs as $key => $label)
            <button
                type="button"
                wire:click="setActiveReport('{{ $key }}')"
                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer {{ $activeReport === $key ? 'bg-brand-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Filters Bar -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            <!-- Class Filter -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="classId" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                    <option value="">{{ __('All Classes') }}</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}">{{ $class->title }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Search Filter -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Student, title, code...') }}"
                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm"
                >
            </div>

            @if ($activeReport === 'assignments')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Assignment') }}</label>
                    <select wire:model.live="assignmentId" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="">{{ __('All Assignments') }}</option>
                        @foreach ($assignments as $item)
                            <option value="{{ $item->id }}">{{ $item->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Submission Status') }}</label>
                    <select wire:model.live="assignmentStatus" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="all">{{ __('All Statuses') }}</option>
                        <option value="not_submitted">{{ __('Not Submitted') }}</option>
                        <option value="submitted">{{ __('Submitted') }}</option>
                        <option value="late">{{ __('Late') }}</option>
                        <option value="graded">{{ __('Graded') }}</option>
                    </select>
                </div>
            @elseif ($activeReport === 'quizzes')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Quiz') }}</label>
                    <select wire:model.live="quizId" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="">{{ __('All Quizzes') }}</option>
                        @foreach ($quizzes as $item)
                            <option value="{{ $item->id }}">{{ $item->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('View Mode') }}</label>
                    <select wire:model.live="quizMode" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="overview">{{ __('Quiz Overview') }}</option>
                        <option value="attempts">{{ __('Student Attempts') }}</option>
                        <option value="difficulty">{{ __('Question Difficulty') }}</option>
                    </select>
                </div>
            @elseif ($activeReport === 'free_cards')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Card Status') }}</label>
                    <select wire:model.live="freeCardStatus" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="active">{{ __('Active') }}</option>
                        <option value="under_review">{{ __('Under Review') }}</option>
                        <option value="expired">{{ __('Expired') }}</option>
                        <option value="revoked">{{ __('Revoked') }}</option>
                        <option value="all">{{ __('All Statuses') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Waiver Type') }}</label>
                    <select wire:model.live="freeCardType" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="all">{{ __('All Types') }}</option>
                        <option value="full">{{ __('Full Waiver (100%)') }}</option>
                        <option value="half">{{ __('Half Waiver (50%)') }}</option>
                    </select>
                </div>
            @elseif ($activeReport === 'attendance')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Grouping Mode') }}</label>
                    <select wire:model.live="attendanceMode" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="class">{{ __('By Class') }}</option>
                        <option value="student">{{ __('By Student') }}</option>
                        <option value="date">{{ __('By Date') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Status') }}</label>
                    <select wire:model.live="attendanceStatus" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="all">{{ __('All Statuses') }}</option>
                        <option value="present">{{ __('Present') }}</option>
                        <option value="late">{{ __('Late') }}</option>
                        <option value="absent">{{ __('Absent') }}</option>
                    </select>
                </div>
            @elseif ($activeReport === 'fees')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Fee Month') }}</label>
                    <input type="month" wire:model.live="feeMonth" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Fee Mode') }}</label>
                    <select wire:model.live="feeMode" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="class_summary">{{ __('Class Summary') }}</option>
                        <option value="collections">{{ __('Collected Payments') }}</option>
                        <option value="unpaid">{{ __('Unpaid Students') }}</option>
                    </select>
                </div>
            @elseif ($activeReport === 'printing')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Print Mode') }}</label>
                    <select wire:model.live="printMode" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="records">{{ __('Print Logs') }}</option>
                        <option value="by_material">{{ __('By Material') }}</option>
                        <option value="audit_trail">{{ __('Security Audit Trail') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Print Type') }}</label>
                    <select wire:model.live="printType" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        <option value="all">{{ __('All Types') }}</option>
                        <option value="normal">{{ __('Normal') }}</option>
                        <option value="reprint">{{ __('Reprint') }}</option>
                    </select>
                </div>
            @endif
        </div>

        @if (in_array($activeReport, ['assignments', 'attendance', 'printing', 'free_cards'], true))
            <div class="flex flex-wrap items-end justify-between gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                <div class="flex flex-wrap items-center gap-3">
                    @if ($activeReport === 'assignments')
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Deadline From') }}</label>
                            <input type="date" wire:model.live="assignmentFromDate" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Deadline To') }}</label>
                            <input type="date" wire:model.live="assignmentToDate" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        </div>
                    @elseif (in_array($activeReport, ['attendance', 'printing'], true))
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('From Date') }}</label>
                            <input type="date" wire:model.live="fromDate" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('To Date') }}</label>
                            <input type="date" wire:model.live="toDate" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                        </div>
                    @endif

                    @if ($activeReport === 'free_cards')
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" wire:model.live="onlyReviewDue" class="rounded border-slate-300 text-brand-600">
                            <span>{{ __('Review Due Only (14 days)') }}</span>
                        </label>
                    @endif
                </div>

                <button type="button" wire:click="resetFilters" class="text-xs font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 cursor-pointer">
                    {{ __('Reset Filters') }}
                </button>
            </div>
        @endif
    </div>

    @if ($reportData !== null)
        <!-- KPI Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            @foreach ($reportData['kpis'] as $kpi)
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        {{ $kpi['label'] }}
                    </div>
                    <div class="mt-1 text-xl font-bold text-slate-900 dark:text-white">
                        {{ $kpi['value'] }}
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Tabular Preview -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $reportData['title'] }}</h2>
                @if ($activeReport === 'free_cards' && Route::has('admin.free-cards.index'))
                    <a href="{{ route('admin.free-cards.index') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-500">
                        {{ __('Manage Free Cards ->') }}
                    </a>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            @foreach ($reportData['headings'] as $heading)
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    {{ $heading }}
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse (array_slice($reportData['rows'], 0, 50) as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                @foreach ($row as $cell)
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                        {{ $cell }}
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($reportData['headings']) }}" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                    {{ __('No records match the selected filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (count($reportData['rows']) > 50)
                <div class="px-5 py-3 bg-slate-50 dark:bg-slate-800/40 text-xs text-slate-500 dark:text-slate-400 border-t border-slate-200 dark:border-slate-800">
                    {{ __('Showing first 50 rows in preview. Export CSV, XLSX, or PDF to download all :count rows.', ['count' => count($reportData['rows'])]) }}
                </div>
            @endif
        </div>
    @else
        <!-- Quick Export Console Launchpad for Attendance, Fee Collection, and Daily Print -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">
                    @if ($activeReport === 'attendance')
                        {{ __('Attendance Report Export Ready') }}
                    @elseif ($activeReport === 'fees')
                        {{ __('Monthly Fee Collection & Unpaid Export Ready') }}
                    @else
                        {{ __('Daily Print Activity Export Ready') }}
                    @endif
                </h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                    {{ __('Use the Export CSV, XLSX, or PDF buttons above with your selected filters, or open the dedicated interactive console.') }}
                </p>
            </div>
            <div>
                @if ($activeReport === 'attendance' && Route::has('admin.attendance.reports'))
                    <a href="{{ route('admin.attendance.reports') }}" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-900 dark:bg-slate-700 hover:bg-slate-800">
                        {{ __('Open Attendance Console ->') }}
                    </a>
                @elseif ($activeReport === 'fees' && Route::has('finance.reports'))
                    <a href="{{ route('finance.reports') }}" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-900 dark:bg-slate-700 hover:bg-slate-800">
                        {{ __('Open Finance Reports ->') }}
                    </a>
                @elseif ($activeReport === 'printing' && Route::has('admin.printing.reports'))
                    <a href="{{ route('admin.printing.reports') }}" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-900 dark:bg-slate-700 hover:bg-slate-800">
                        {{ __('Open Print Report Console ->') }}
                    </a>
                @endif
            </div>
        </div>
    @endif
</div>
