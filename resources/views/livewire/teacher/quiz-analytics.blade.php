<div class="space-y-6">
    {{-- Header with Breadcrumb and Actions --}}
    <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 sm:p-8 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-2">
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                    <a href="{{ route('teacher.quizzes.index') }}" class="hover:text-brand-600 transition-colors">
                        {{ __('Quizzes') }}
                    </a>
                    <span>/</span>
                    <span class="text-slate-900 dark:text-slate-200 truncate max-w-xs">{{ $quiz->title }}</span>
                    <span>/</span>
                    <span class="text-brand-600 dark:text-brand-400">{{ __('Results & Analytics') }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $quiz->title }}
                    </h1>
                    <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider {{ $quiz->isPublished() ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300' }}">
                        {{ $quiz->status->label() }}
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                        {{ $quiz->mode->label() }}
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                        👁 {{ $quiz->show_answers_policy->label() }}
                    </span>
                </div>

                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    {{ __('Attached to:') }} <strong class="text-slate-700 dark:text-slate-200">{{ $quiz->getAttachmentTargetLabel() }}</strong>
                    • {{ __('Total Marks:') }} <strong class="text-slate-700 dark:text-slate-200">{{ number_format($quiz->total_marks, 1) }} pts</strong>
                    • {{ __('Pass Mark:') }} <strong class="text-slate-700 dark:text-slate-200">{{ number_format($quiz->pass_percentage, 0) }}%</strong>
                </p>
            </div>

            {{-- Action Buttons --}}
            <div class="flex flex-wrap items-center gap-3">
                @if ($summary['pending_grading_count'] > 0)
                    <a
                        href="{{ route('teacher.quizzes.grading', ['quiz' => $quiz->id]) }}"
                        class="inline-flex items-center px-4 py-2.5 bg-amber-500 hover:bg-amber-600 text-white text-sm font-bold rounded-2xl shadow-sm transition-colors"
                    >
                        <svg class="h-4 w-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        {{ __('Manual Grading Queue (:count)', ['count' => $summary['pending_grading_count']]) }}
                    </a>
                @endif

                <div class="inline-flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="exportCsv"
                        class="inline-flex items-center px-3.5 py-2.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-semibold rounded-2xl border border-slate-300 dark:border-slate-600 shadow-xs transition-colors"
                    >
                        <svg class="h-4 w-4 mr-2 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        {{ __('Export CSV') }}
                    </button>
                    <button
                        type="button"
                        wire:click="exportXlsx"
                        class="inline-flex items-center px-3.5 py-2.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-semibold rounded-2xl border border-slate-300 dark:border-slate-600 shadow-xs transition-colors"
                    >
                        {{ __('Export XLSX') }}
                    </button>
                    <button
                        type="button"
                        wire:click="exportPdf"
                        class="inline-flex items-center px-3.5 py-2.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-semibold rounded-2xl border border-slate-300 dark:border-slate-600 shadow-xs transition-colors"
                    >
                        {{ __('Export PDF') }}
                    </button>
                </div>

                <a
                    href="{{ route('teacher.quizzes.index') }}"
                    class="inline-flex items-center px-4 py-2.5 bg-slate-100 dark:bg-slate-700/60 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold rounded-2xl transition-colors"
                >
                    &larr; {{ __('Back to Quizzes') }}
                </a>
            </div>
        </div>

        {{-- Tabs Navigation --}}
        <div class="mt-8 border-b border-slate-200 dark:border-slate-700 flex flex-wrap gap-2 sm:gap-6">
            <button
                type="button"
                wire:click="setActiveTab('summary')"
                class="pb-3 px-1 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 {{ $activeTab === 'summary' ? 'border-brand-600 text-brand-600 dark:border-brand-400 dark:text-brand-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}"
            >
                <span>📊</span>
                <span>{{ __('Summary & Key Metrics') }}</span>
            </button>

            <button
                type="button"
                wire:click="setActiveTab('students')"
                class="pb-3 px-1 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 {{ $activeTab === 'students' ? 'border-brand-600 text-brand-600 dark:border-brand-400 dark:text-brand-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}"
            >
                <span>👥</span>
                <span>{{ __('Student Results') }} ({{ count($students) }})</span>
            </button>

            <button
                type="button"
                wire:click="setActiveTab('questions')"
                class="pb-3 px-1 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 {{ $activeTab === 'questions' ? 'border-brand-600 text-brand-600 dark:border-brand-400 dark:text-brand-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}"
            >
                <span>❓</span>
                <span>{{ __('Question Item Analysis') }} ({{ count($questions) }})</span>
            </button>

            <button
                type="button"
                wire:click="setActiveTab('difficulty')"
                class="pb-3 px-1 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 {{ $activeTab === 'difficulty' ? 'border-brand-600 text-brand-600 dark:border-brand-400 dark:text-brand-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}"
            >
                <span>🎯</span>
                <span>{{ __('Difficulty Breakdown') }}</span>
            </button>
        </div>
    </div>

    {{-- TAB 1: SUMMARY & KEY METRICS --}}
    @if ($activeTab === 'summary')
        <div class="space-y-6">
            {{-- Metrics Grid (6 KPI Cards) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
                {{-- 1. Class Average --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Class Average') }}</span>
                        <span class="text-lg">📈</span>
                    </div>
                    <div class="text-2xl font-black text-slate-900 dark:text-white">
                        {{ $summary['class_average_percentage'] }}%
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ $summary['class_average_score'] }} / {{ $summary['total_marks'] }} {{ __('pts') }}
                    </div>
                </div>

                {{-- 2. Pass Rate --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Pass Rate') }}</span>
                        <span class="text-lg">🏅</span>
                    </div>
                    <div class="text-2xl font-black {{ $summary['pass_rate'] >= 70 ? 'text-emerald-600 dark:text-emerald-400' : ($summary['pass_rate'] >= 50 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                        {{ $summary['pass_rate'] }}%
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ __('Target: :pass%', ['pass' => $quiz->pass_percentage]) }}
                    </div>
                </div>

                {{-- 3. Total Participants --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Participants') }}</span>
                        <span class="text-lg">👥</span>
                    </div>
                    <div class="text-2xl font-black text-slate-900 dark:text-white">
                        {{ $summary['distinct_students'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ $summary['total_attempts'] }} {{ __('total attempts') }}
                    </div>
                </div>

                {{-- 4. Score Range --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Score Range') }}</span>
                        <span class="text-lg">🎯</span>
                    </div>
                    <div class="text-2xl font-black text-slate-900 dark:text-white">
                        {{ $summary['highest_score'] }} / {{ $summary['lowest_score'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ __('Median:') }} {{ $summary['median_score'] }} {{ __('pts') }}
                    </div>
                </div>

                {{-- 5. Average Duration --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Avg Time') }}</span>
                        <span class="text-lg">⏱</span>
                    </div>
                    <div class="text-2xl font-black text-slate-900 dark:text-white">
                        @php
                            $mins = (int) floor($summary['average_duration_seconds'] / 60);
                            $secs = $summary['average_duration_seconds'] % 60;
                        @endphp
                        {{ $mins }}m {{ $secs }}s
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ $quiz->time_limit_minutes ? __('Limit: :min min', ['min' => $quiz->time_limit_minutes]) : __('No time limit') }}
                    </div>
                </div>

                {{-- 6. Pending Grading --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-5 border border-slate-200 dark:border-slate-700 shadow-xs">
                    <div class="flex items-center justify-between text-slate-400 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider">{{ __('Manual Queue') }}</span>
                        <span class="text-lg">📝</span>
                    </div>
                    <div class="text-2xl font-black {{ $summary['pending_grading_count'] > 0 ? 'text-amber-500' : 'text-emerald-600 dark:text-emerald-400' }}">
                        {{ $summary['pending_grading_count'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium">
                        {{ $summary['pending_grading_count'] > 0 ? __('Requires teacher marking') : __('All marked!') }}
                    </div>
                </div>
            </div>

            {{-- Policy & Quiz Configuration Overview --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- Show Answers Policy Card --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <span class="text-2xl">👁</span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                {{ __('Show-Answers Policy:') }} {{ $quiz->show_answers_policy->label() }}
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $quiz->show_answers_policy->description() }}
                            </p>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-700 space-y-2 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-medium text-slate-600 dark:text-slate-400">{{ __('Policy Mode:') }}</span>
                            <span class="font-bold text-slate-900 dark:text-white uppercase">{{ $quiz->show_answers_policy->value }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-medium text-slate-600 dark:text-slate-400">{{ __('Current Student Visibility:') }}</span>
                            <span class="font-bold {{ $quiz->canShowAnswersToUser() ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                                {{ $quiz->canShowAnswersToUser() ? __('Revealed to Students') : __('Hidden from Students') }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-medium text-slate-600 dark:text-slate-400">{{ __('Availability Deadline:') }}</span>
                            <span class="font-bold text-slate-900 dark:text-white">
                                {{ $quiz->ends_at ? $quiz->ends_at->format('M j, Y H:i') : __('No deadline set') }}
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Quiz Execution Parameters --}}
                <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <span class="text-2xl">⚙️</span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                {{ __('Quiz Rules & Settings') }}
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ __('Parameters configured for attempt runner and grading') }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-700">
                            <span class="text-slate-500 block">{{ __('Shuffle Questions:') }}</span>
                            <strong class="text-slate-900 dark:text-white">{{ $quiz->shuffle_questions ? __('Enabled') : __('Disabled') }}</strong>
                        </div>
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-700">
                            <span class="text-slate-500 block">{{ __('Shuffle Options:') }}</span>
                            <strong class="text-slate-900 dark:text-white">{{ $quiz->shuffle_options ? __('Enabled') : __('Disabled') }}</strong>
                        </div>
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-700">
                            <span class="text-slate-500 block">{{ __('Negative Marking:') }}</span>
                            <strong class="text-slate-900 dark:text-white">{{ $quiz->allow_negative_marking ? __('Enabled') : __('Disabled') }}</strong>
                        </div>
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-700">
                            <span class="text-slate-500 block">{{ __('Max Attempts Allowed:') }}</span>
                            <strong class="text-slate-900 dark:text-white">{{ $quiz->max_attempts ?: __('Unlimited') }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 2: STUDENT RESULTS & RANKING --}}
    @if ($activeTab === 'students')
        <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 sm:p-8 space-y-6 shadow-xs">
            {{-- Filter and Search Controls --}}
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4">
                {{-- Search Box --}}
                <div class="relative flex-1 max-w-md">
                    <svg class="h-4 w-4 absolute left-3.5 top-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search by student name, email, admission no...') }}"
                        class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-700/50 border border-slate-300 dark:border-slate-600 rounded-2xl text-sm text-slate-900 dark:text-white placeholder-slate-400 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                    />
                </div>

                {{-- Status Filter Buttons --}}
                <div class="flex items-center gap-1.5 p-1 bg-slate-100 dark:bg-slate-700/60 rounded-2xl">
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'all')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors {{ $statusFilter === 'all' ? 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900' }}"
                    >
                        {{ __('All') }}
                    </button>
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'passed')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors {{ $statusFilter === 'passed' ? 'bg-white dark:bg-slate-800 text-emerald-600 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-emerald-600' }}"
                    >
                        {{ __('Passed') }}
                    </button>
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'failed')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors {{ $statusFilter === 'failed' ? 'bg-white dark:bg-slate-800 text-rose-600 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-rose-600' }}"
                    >
                        {{ __('Not Passed') }}
                    </button>
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'pending')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors {{ $statusFilter === 'pending' ? 'bg-white dark:bg-slate-800 text-amber-600 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-amber-600' }}"
                    >
                        {{ __('Needs Review') }}
                    </button>
                </div>
            </div>

            {{-- Students Data Table --}}
            <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
                <table class="w-full text-left text-sm text-slate-600 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-700/50 text-xs uppercase font-bold text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-3 px-4">{{ __('#') }}</th>
                            <th class="py-3 px-4 cursor-pointer hover:text-brand-600" wire:click="setSort('name')">
                                {{ __('Student') }} {!! $sortBy === 'name' ? ($sortDir === 'asc' ? '↑' : '↓') : '' !!}
                            </th>
                            <th class="py-3 px-4 cursor-pointer hover:text-brand-600" wire:click="setSort('attempts_count')">
                                {{ __('Attempts') }} {!! $sortBy === 'attempts_count' ? ($sortDir === 'asc' ? '↑' : '↓') : '' !!}
                            </th>
                            <th class="py-3 px-4 cursor-pointer hover:text-brand-600" wire:click="setSort('best_score')">
                                {{ __('Best Score') }} {!! $sortBy === 'best_score' ? ($sortDir === 'asc' ? '↑' : '↓') : '' !!}
                            </th>
                            <th class="py-3 px-4 cursor-pointer hover:text-brand-600" wire:click="setSort('percentage')">
                                {{ __('Percentage') }} {!! $sortBy === 'percentage' ? ($sortDir === 'asc' ? '↑' : '↓') : '' !!}
                            </th>
                            <th class="py-3 px-4">{{ __('Result') }}</th>
                            <th class="py-3 px-4 cursor-pointer hover:text-brand-600" wire:click="setSort('date')">
                                {{ __('Latest Attempt') }} {!! $sortBy === 'date' ? ($sortDir === 'asc' ? '↑' : '↓') : '' !!}
                            </th>
                            <th class="py-3 px-4">{{ __('Grading Status') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @forelse ($students as $index => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors">
                                <td class="py-3.5 px-4 font-mono text-xs text-slate-400">{{ $index + 1 }}</td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                        <span>{{ $row['name'] }}</span>
                                        @if ($row['reward_sticker'])
                                            <span title="{{ __('Awarded Sticker: :st', ['st' => $row['reward_sticker']]) }}">⭐</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-400">
                                        {{ $row['email'] }}
                                        @if ($row['admission_number'])
                                            • <span class="font-mono">{{ $row['admission_number'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 font-medium">
                                    {{ $row['attempts_count'] }}
                                </td>
                                <td class="py-3.5 px-4 font-bold text-slate-900 dark:text-white">
                                    {{ $row['best_score'] }} / {{ $row['total_marks'] }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-extrabold {{ $row['is_passed'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        {{ $row['best_percentage'] }}%
                                    </span>
                                </td>
                                <td class="py-3.5 px-4">
                                    @if ($row['is_passed'])
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                            ✓ {{ __('PASSED') }}
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                            ✕ {{ __('NOT PASSED') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-xs">
                                    <div>{{ $row['latest_completed_at'] ?? 'N/A' }}</div>
                                    <div class="text-slate-400">
                                        @php
                                            $tMins = (int) floor($row['latest_time_spent_seconds'] / 60);
                                            $tSecs = $row['latest_time_spent_seconds'] % 60;
                                        @endphp
                                        ⏱ {{ $tMins }}m {{ $tSecs }}s
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    @if ($row['is_fully_graded'])
                                        <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300">
                                            {{ __('Graded') }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                            ⏳ {{ __('Pending Review') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <button
                                        type="button"
                                        wire:click="viewAttempt({{ $row['latest_attempt_id'] }})"
                                        class="px-3 py-1.5 rounded-xl bg-brand-50 hover:bg-brand-100 dark:bg-brand-950/40 dark:hover:bg-brand-900/60 text-brand-700 dark:text-brand-300 text-xs font-bold transition-colors"
                                    >
                                        {{ __('Review Attempt') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-8 text-center text-slate-400">
                                    {{ __('No student attempts match your criteria.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 3: QUESTION ITEM ANALYSIS --}}
    @if ($activeTab === 'questions')
        <div class="space-y-6">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 shadow-xs">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-2">
                    {{ __('Question-by-Question Item Analysis') }}
                </h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    {{ __('Detailed success rates, average marks, and option choice distribution across all submitted attempts.') }}
                </p>
            </div>

            <div class="space-y-4">
                @forelse ($questions as $q)
                    <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 space-y-4 shadow-xs">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-slate-100 dark:bg-slate-700 font-mono text-xs font-bold text-slate-700 dark:text-slate-300">
                                    #{{ $q['order_position'] }}
                                </span>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white text-base">
                                        {{ $q['title'] }}
                                    </h4>
                                    <div class="flex items-center gap-2 text-xs text-slate-400">
                                        <span>{{ $q['type_label'] }}</span>
                                        <span>•</span>
                                        <span class="font-semibold {{ $q['difficulty'] === 'easy' ? 'text-emerald-600' : ($q['difficulty'] === 'hard' ? 'text-rose-600' : 'text-amber-600') }}">
                                            {{ $q['difficulty_label'] }}
                                        </span>
                                        <span>•</span>
                                        <span>{{ $q['max_marks'] }} {{ __('marks') }}</span>
                                    </div>
                                </div>
                            </div>

                            {{-- Success Rate Badge --}}
                            <div class="flex items-center gap-4">
                                <div class="text-right">
                                    <div class="text-xs text-slate-400 font-semibold uppercase">{{ __('Success Rate') }}</div>
                                    <div class="text-xl font-black {{ $q['success_rate'] >= 70 ? 'text-emerald-600 dark:text-emerald-400' : ($q['success_rate'] >= 40 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                                        {{ $q['success_rate'] }}%
                                    </div>
                                </div>
                                <div class="w-24 bg-slate-100 dark:bg-slate-700 h-3 rounded-full overflow-hidden">
                                    <div
                                        class="h-full rounded-full {{ $q['success_rate'] >= 70 ? 'bg-emerald-500' : ($q['success_rate'] >= 40 ? 'bg-amber-500' : 'bg-rose-500') }}"
                                        style="width: {{ $q['success_rate'] }}%"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        {{-- Question text prompt --}}
                        <div class="text-xs text-slate-600 dark:text-slate-300 p-3 bg-slate-50 dark:bg-slate-700/30 rounded-xl">
                            {{ $q['question_text'] }}
                        </div>

                        {{-- Response Metrics Bar --}}
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/60 dark:border-slate-700">
                                <span class="text-slate-400 block">{{ __('Total Responses:') }}</span>
                                <strong class="text-slate-900 dark:text-white font-bold">{{ $q['total_responses'] }}</strong>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/60 dark:border-slate-700">
                                <span class="text-slate-400 block">{{ __('Correct Count:') }}</span>
                                <strong class="text-emerald-600 dark:text-emerald-400 font-bold">{{ $q['correct_count'] }}</strong>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/60 dark:border-slate-700">
                                <span class="text-slate-400 block">{{ __('Incorrect Count:') }}</span>
                                <strong class="text-rose-600 dark:text-rose-400 font-bold">{{ $q['incorrect_count'] }}</strong>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200/60 dark:border-slate-700">
                                <span class="text-slate-400 block">{{ __('Avg Marks Earned:') }}</span>
                                <strong class="text-slate-900 dark:text-white font-bold">{{ $q['average_marks'] }} / {{ $q['max_marks'] }}</strong>
                            </div>
                        </div>

                        {{-- Option Choice Distribution --}}
                        @if (! empty($q['options_distribution']))
                            <div class="space-y-2 pt-2 border-t border-slate-100 dark:border-slate-700">
                                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ __('Option Choice Breakdown:') }}</span>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    @foreach ($q['options_distribution'] as $optDist)
                                        <div class="p-2.5 rounded-xl border text-xs flex items-center justify-between {{ $optDist['is_correct'] ? 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/40 dark:bg-emerald-950/20' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800' }}">
                                            <div class="flex items-center gap-2">
                                                @if ($optDist['is_correct'])
                                                    <span class="text-emerald-600 font-bold">✓</span>
                                                @endif
                                                <span class="font-medium text-slate-800 dark:text-slate-200">{{ $optDist['option_text'] }}</span>
                                            </div>
                                            <div class="flex items-center gap-2 text-right">
                                                <span class="font-bold text-slate-900 dark:text-white">{{ $optDist['chosen_count'] }}</span>
                                                <span class="text-slate-400 text-2xs">({{ $optDist['percentage'] }}%)</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-12 text-center text-slate-400">
                        {{ __('No questions found in this quiz.') }}
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    {{-- TAB 4: DIFFICULTY BREAKDOWN --}}
    @if ($activeTab === 'difficulty')
        <div class="space-y-6">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-6 shadow-xs">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-2">
                    {{ __('Performance by Question Difficulty') }}
                </h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    {{ __('Analyze how students handle Easy, Medium, and Hard challenges to calibrate assessment rigor.') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                @foreach ($difficulty as $diffKey => $diff)
                    @php
                        $colorClass = match ($diffKey) {
                            'easy' => 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/20 dark:bg-emerald-950/20',
                            'hard' => 'border-rose-200 dark:border-rose-800 bg-rose-50/20 dark:bg-rose-950/20',
                            default => 'border-amber-200 dark:border-amber-800 bg-amber-50/20 dark:bg-amber-950/20',
                        };
                        $accentColor = match ($diffKey) {
                            'easy' => 'text-emerald-600 dark:text-emerald-400',
                            'hard' => 'text-rose-600 dark:text-rose-400',
                            default => 'text-amber-600 dark:text-amber-400',
                        };
                        $barColor = match ($diffKey) {
                            'easy' => 'bg-emerald-500',
                            'hard' => 'bg-rose-500',
                            default => 'bg-amber-500',
                        };
                    @endphp

                    <div class="bg-white dark:bg-slate-800 rounded-3xl border {{ $colorClass }} p-6 space-y-5 shadow-xs flex flex-col justify-between">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider {{ $colorClass }} {{ $accentColor }}">
                                    {{ $diff['label'] }}
                                </span>
                                <span class="text-xs text-slate-400 font-semibold">
                                    {{ $diff['question_count'] }} {{ __('Questions') }}
                                </span>
                            </div>

                            <div>
                                <div class="text-3xl font-black {{ $accentColor }}">
                                    {{ $diff['accuracy_percentage'] }}%
                                </div>
                                <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ __('Accuracy & Mark Realization') }}
                                </div>
                            </div>

                            {{-- Progress bar --}}
                            <div class="w-full bg-slate-100 dark:bg-slate-700 h-2.5 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $diff['accuracy_percentage'] }}%"></div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-slate-200/60 dark:border-slate-700/60 space-y-2 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">{{ __('Allocated Marks:') }}</span>
                                <strong class="text-slate-900 dark:text-white">{{ $diff['total_allocated_marks'] }} pts</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">{{ __('Total Answers:') }}</span>
                                <strong class="text-slate-900 dark:text-white">{{ $diff['total_responses'] }}</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">{{ __('Correct Answers:') }}</span>
                                <strong class="text-emerald-600 font-bold">{{ $diff['correct_responses'] }}</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">{{ __('Avg Marks Earned:') }}</span>
                                <strong class="text-slate-900 dark:text-white font-bold">{{ $diff['average_marks_earned'] }} pts</strong>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ATTEMPT REVIEW MODAL --}}
    @if ($showAttemptModal && $selectedAttempt)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-3xl max-w-3xl w-full max-h-[90vh] overflow-hidden flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700">
                {{-- Modal Header --}}
                <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white">
                            {{ __('Attempt Review:') }} {{ $selectedAttempt->user?->name }}
                        </h3>
                        <p class="text-xs text-slate-400">
                            {{ __('Attempt #:num • Finished :date', ['num' => $selectedAttempt->attempt_number, 'date' => $selectedAttempt->completed_at?->format('M j, Y H:i') ?? __('In Progress')]) }}
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeAttemptModal"
                        class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-xl"
                    >
                        ✕
                    </button>
                </div>

                {{-- Modal Content: Attempt score summary and answers review --}}
                <div class="p-6 overflow-y-auto space-y-6 flex-1">
                    {{-- Score Summary Banner --}}
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <span class="text-xs text-slate-400 block font-semibold uppercase">{{ __('Score Earned') }}</span>
                            <span class="text-2xl font-black text-slate-900 dark:text-white">
                                {{ $selectedAttempt->score }} / {{ $selectedAttempt->total_marks }} ({{ $selectedAttempt->percentage }}%)
                            </span>
                        </div>
                        <div>
                            @if ($selectedAttempt->passed)
                                <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                    ✓ {{ __('PASSED') }}
                                </span>
                            @else
                                <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                    ✕ {{ __('NOT PASSED') }}
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Question-by-question breakdown --}}
                    <div class="space-y-4">
                        <h4 class="text-xs font-bold uppercase text-slate-400 tracking-wider">
                            {{ __('Question Responses (:count)', ['count' => $selectedAttempt->answers->count()]) }}
                        </h4>

                        @foreach ($selectedAttempt->answers as $ans)
                            @php
                                $q = $ans->question;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $ans->is_correct === true ? 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/20 dark:bg-emerald-950/20' : ($ans->is_correct === false ? 'border-rose-200 dark:border-rose-800 bg-rose-50/20 dark:bg-rose-950/20' : 'border-slate-200 dark:border-slate-700') }} space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-bold text-slate-700 dark:text-slate-300">
                                        {{ $q?->title ?? __('Question') }} • {{ $q?->type->label() }}
                                    </span>
                                    <span class="font-mono font-bold {{ $ans->is_correct === true ? 'text-emerald-600' : ($ans->is_correct === false ? 'text-rose-600' : 'text-slate-400') }}">
                                        {{ $ans->marks_awarded ?? 0 }} {{ __('Marks') }}
                                    </span>
                                </div>

                                <div class="text-xs text-slate-600 dark:text-slate-300">
                                    {{ $q?->question_text }}
                                </div>

                                <div class="text-xs pt-2 border-t border-slate-100 dark:border-slate-700 space-y-1">
                                    @if ($ans->selectedOption)
                                        <div>
                                            <span class="text-slate-400">{{ __('Selected:') }}</span>
                                            <strong class="text-slate-900 dark:text-white">{{ $ans->selectedOption->option_text }}</strong>
                                        </div>
                                    @elseif (! empty($ans->selected_option_ids))
                                        @php
                                            $optTexts = $q?->options->whereIn('id', $ans->selected_option_ids)->pluck('option_text')->implode(', ');
                                        @endphp
                                        <div>
                                            <span class="text-slate-400">{{ __('Selected:') }}</span>
                                            <strong class="text-slate-900 dark:text-white">{{ $optTexts }}</strong>
                                        </div>
                                    @elseif ($ans->text_answer)
                                        <div>
                                            <span class="text-slate-400">{{ __('Answer:') }}</span>
                                            <strong class="text-slate-900 dark:text-white">{{ $ans->text_answer }}</strong>
                                        </div>
                                    @endif

                                    @if ($ans->feedback)
                                        <div class="mt-1 text-primary-700 dark:text-primary-300">
                                            <strong>{{ __('Feedback:') }}</strong> {{ $ans->feedback }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="p-4 border-t border-slate-200 dark:border-slate-700 flex justify-end">
                    <button
                        type="button"
                        wire:click="closeAttemptModal"
                        class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold rounded-xl"
                    >
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
