<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Student Portal Dashboard') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ __('Manage your classes, digital QR attendance pass, coursework, and quizzes (§7.2)') }}</p>
        </div>
        @if ($hasStudentRecord && $student)
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('student.live-quiz') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5 14.25 2.25 12 10.5h8.25L9.75 21.75 12 13.5H3.75Z" />
                    </svg>
                    <span>{{ __('Live Class Quiz') }}</span>
                </a>
                <a href="{{ route('student.materials.index', ['student' => $student->id]) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/60 dark:hover:bg-indigo-900/80 border border-indigo-200 dark:border-indigo-800/80 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                    </svg>
                    <span>{{ __('Lecture Materials') }}</span>
                </a>
                <a href="{{ route('student.fees') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 dark:text-emerald-300 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/80 border border-emerald-200 dark:border-emerald-800/80 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <span>{{ __('Fees & Upload Slip') }}</span>
                </a>
                <a href="{{ route('student.profile') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 shadow-xs transition-colors">
                    <svg class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                    </svg>
                    <span>{{ __('My Full Profile') }}</span>
                </a>
                <a href="{{ route('students.id-card', $student) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-brand-700 bg-brand-50 hover:bg-brand-100 dark:text-brand-300 dark:bg-brand-950/60 dark:hover:bg-brand-900/80 border border-brand-200 dark:border-brand-800/80 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.5V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span>{{ __('ID Card PDF') }}</span>
                </a>
            </div>
        @endif
    </div>

    @if (! $hasStudentRecord || ! $student)
        <!-- Unlinked Student Notice -->
        <div class="rounded-3xl border border-amber-200 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/30 p-8 text-center space-y-4">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-100 dark:bg-amber-900/60 text-amber-600 dark:text-amber-300 flex items-center justify-center text-3xl font-black">
                ⚠️
            </div>
            <div class="max-w-md mx-auto space-y-2">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('No Enrolled Student Profile Linked') }}</h3>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    {{ __('Your user account is registered with student permissions, but is not currently linked to an active student record. If you have been issued a Student ID code, please activate it below or contact the institute registrar.') }}
                </p>
            </div>
            <div class="pt-2">
                <a href="{{ route('student.activate') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm transition-all">
                    <span>{{ __('Activate Student Code (§7.2)') }}</span>
                </a>
            </div>
        </div>
    @elseif ($student->isSuspended() || $student->hasLeft())
        <!-- Suspended / Left Restricted Notice (§5.3) -->
        <div class="rounded-3xl border {{ $student->hasLeft() ? 'border-rose-200 bg-rose-50/70 dark:border-rose-900 dark:bg-rose-950/30' : 'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30' }} p-8 text-center space-y-4">
            <div class="w-16 h-16 mx-auto rounded-2xl {{ $student->hasLeft() ? 'bg-rose-100 text-rose-600 dark:bg-rose-900/60 dark:text-rose-300' : 'bg-amber-100 text-amber-600 dark:bg-amber-900/60 dark:text-amber-300' }} flex items-center justify-center text-3xl font-black">
                {{ $student->hasLeft() ? '🚫' : '⏸️' }}
            </div>
            <div class="max-w-lg mx-auto space-y-2">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $student->resolvedStatus()->badgeClasses() }}">
                    {{ $student->resolvedStatus()->label() }}
                </span>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">
                    {{ $student->hasLeft() ? __('Student Enrollment Closed') : __('Student Access Temporarily Suspended') }}
                </h3>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    @if ($student->status_reason)
                        <strong>{{ __('Reason:') }}</strong> {{ $student->status_reason }}
                    @else
                        {{ __('Please contact the institution administration office for assistance regarding your enrollment status.') }}
                    @endif
                </p>
                @if ($student->status_changed_at)
                    <p class="text-[11px] font-mono text-slate-400">
                        {{ __('Updated on :date', ['date' => $student->status_changed_at->format('M d, Y H:i')]) }}
                    </p>
                @endif
            </div>
        </div>
    @else
        <!-- Student Digital Identity & Attendance Pass Card (§5.3, §7.2, §7.3) -->
        <div class="bg-gradient-to-r from-brand-900 via-brand-800 to-indigo-950 text-white rounded-3xl p-6 sm:p-7 shadow-xl relative overflow-hidden border border-brand-700/50">
            <div class="absolute -right-12 -top-12 w-56 h-56 rounded-full bg-brand-500/10 blur-3xl pointer-events-none"></div>
            <div class="flex flex-col md:flex-row items-center justify-between gap-6 relative z-10">
                <div class="flex flex-col sm:flex-row items-center gap-5 text-center sm:text-left">
                    <div class="w-20 h-20 rounded-2xl bg-white/10 backdrop-blur-md border border-white/20 flex items-center justify-center overflow-hidden shrink-0 shadow-inner">
                        @if ($student->photo_file_id && $student->photo)
                            <img src="{{ route('files.download', $student->photo->uuid) }}" alt="{{ $student->full_name }}" class="w-full h-full object-cover" />
                        @else
                            <span class="font-black text-2xl text-accent-400">
                                {{ strtoupper(substr($student->first_name, 0, 1)) }}{{ strtoupper(substr($student->last_name, 0, 1)) }}
                            </span>
                        @endif
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                            <h2 class="text-xl sm:text-2xl font-black tracking-tight text-white">{{ $student->full_name }}</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                {{ __('Active Pass') }}
                            </span>
                            @if ($student->activeToken)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-brand-500/30 text-brand-200 border border-brand-400/30">
                                    v{{ $student->activeToken->version }}
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-brand-200 font-mono tracking-wide">
                            {{ $student->student_code }} &bull; {{ $student->institution?->name ?? __('Institute Student') }}
                        </p>
                        <p class="text-[11px] text-brand-300 flex items-center justify-center sm:justify-start gap-1.5">
                            <svg class="w-3.5 h-3.5 text-accent-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342" />
                            </svg>
                            <span>{{ __('Enrolled in :count Active Classes', ['count' => $enrolledClassesCount]) }}</span>
                        </p>
                    </div>
                </div>

                <!-- Digital QR Pass Trigger Card -->
                <div class="bg-white dark:bg-slate-900 p-3.5 rounded-2xl shadow-xl shrink-0 text-center border border-white/20 dark:border-slate-800">
                    <button type="button" wire:click="openQrModal" class="group block cursor-pointer transition-transform hover:scale-[1.02] active:scale-[0.98]">
                        <div class="w-24 h-24 bg-white rounded-xl p-1.5 flex items-center justify-center border border-slate-100 shadow-inner">
                            @if ($qrSvg)
                                <div class="w-full h-full [&>svg]:w-full [&>svg]:h-full [&>svg]:rounded-lg">
                                    {!! $qrSvg !!}
                                </div>
                            @else
                                <div class="w-full h-full bg-slate-900 rounded-lg flex items-center justify-center text-white text-[9px] font-mono">
                                    [QR CODE]
                                </div>
                            @endif
                        </div>
                        <div class="mt-1.5 flex items-center justify-center gap-1 text-[10px] font-bold text-slate-800 dark:text-slate-200 group-hover:text-brand-600 dark:group-hover:text-brand-400">
                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                            </svg>
                            <span>{{ __('Tap to Zoom Pass') }}</span>
                        </div>
                    </button>
                </div>
            </div>
        </div>

        <!-- Academic Overview Stats -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <x-card class="border-l-4 border-l-brand-600">
                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Enrolled Classes') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $enrolledClassesCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Active academic schedule') }}</p>
            </x-card>

            <x-card class="border-l-4 border-l-emerald-500">
                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Attendance Pass') }}</p>
                <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ __('Active') }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Valid for Kiosk Scans (§7.4)') }}</p>
            </x-card>

            <x-card class="border-l-4 border-l-amber-500">
                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Pending Coursework') }}</p>
                <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $pendingAssignmentsCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Assignments due soon') }}</p>
            </x-card>

            <x-card class="border-l-4 border-l-purple-500">
                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Quizzes & Papers') }}</p>
                <p class="text-2xl font-black text-purple-600 dark:text-purple-400 mt-1">{{ $availableQuizzesCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Active test assessments') }}</p>
            </x-card>
        </div>

        <!-- Personal Learning Analytics Charts (Chart.js) -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-chart
                id="student-attendance-breakdown"
                type="doughnut"
                :title="__('My Attendance Summary')"
                :subtitle="__('Present, late, and absent class attendance counts')"
                :labels="$charts['attendance_breakdown']['labels']"
                :datasets="$charts['attendance_breakdown']['datasets']"
            />

            <x-chart
                id="student-quiz-scores"
                type="line"
                :title="__('Recent Quiz Performance')"
                :subtitle="__('Percentage scores across your latest completed quizzes')"
                :labels="$charts['quiz_scores']['labels']"
                :datasets="$charts['quiz_scores']['datasets']"
            />
        </div>

        <!-- Main Content Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left: Classes, Pending Coursework, Available Quizzes (2 Cols) -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Enrolled Classes (§7.1) -->
                <x-card :title="__('My Institute Classes')">
                    @if ($student->classes->isEmpty())
                        <div class="p-6 text-center text-xs text-slate-500 dark:text-slate-400 space-y-2">
                            <p>{{ __('You are not currently enrolled in any institute classes.') }}</p>
                            <a href="{{ route('public.classes') }}" class="font-bold text-brand-600 dark:text-brand-400 hover:underline">
                                {{ __('Browse Available Classes & Apply') }} &rarr;
                            </a>
                        </div>
                    @else
                        <div class="space-y-4">
                            @foreach ($student->classes as $class)
                                <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-brand-200 dark:hover:border-brand-800 transition-colors space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
                                            {{ $class->subject ?? __('Class') }}
                                        </span>
                                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                            {{ $class->teacher?->name ?? __('Lecturer') }}
                                        </span>
                                    </div>
                                    <div>
                                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $class->title }}</h3>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                            {{ $class->room ?: __('Main Hall') }} &bull; {{ $class->schedule_info ?: __('Regular Schedule') }}
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
                                        @php
                                            $freeCard = $student->getActiveFreeCard($class->id);
                                        @endphp
                                        @if ($freeCard)
                                            <span class="text-emerald-700 dark:text-emerald-300 font-semibold text-[11px] inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800/60">
                                                ✓ {{ $freeCard->isFull() ? __('Free Card: 100% Waiver') : __('Free Card: 50% Concession') }}
                                            </span>
                                        @else
                                            <span class="text-emerald-700 dark:text-emerald-400 font-semibold text-[11px] inline-flex items-center gap-1">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                                </svg>
                                                {{ __('Enrolled') }}
                                            </span>
                                        @endif
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('student.assignments.index') }}" class="px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                                                {{ __('Coursework') }}
                                            </a>
                                            <a href="{{ route('student.profile') }}?tab=classes" class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors">
                                                {{ __('Class Details') }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-card>

                <!-- Pending Coursework Assignments (§8, T-5.2) -->
                <x-card :title="__('Upcoming Assignments & Coursework')">
                    @if ($pendingAssignments->isEmpty())
                        <div class="p-6 text-center text-xs text-slate-500 dark:text-slate-400">
                            <p>{{ __('No pending coursework due right now. You are all caught up!') }}</p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($pendingAssignments as $assignment)
                                <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $assignment->title }}</span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                                {{ __('Due') }}: {{ $assignment->deadline->format('M d, H:i') }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ $assignment->schoolClass?->title ?? __('Institute Class') }} &bull; {{ $assignment->total_marks }} {{ __('Marks') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('student.assignments.show', $assignment) }}" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors shrink-0">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.5V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                        </svg>
                                        <span>{{ __('Submit Work') }}</span>
                                    </a>
                                </div>
                            @endforeach
                            <div class="pt-2 text-right">
                                <a href="{{ route('student.assignments.index') }}" class="text-xs font-bold text-brand-600 dark:text-brand-400 hover:underline">
                                    {{ __('View All Coursework & Submissions') }} &rarr;
                                </a>
                            </div>
                        </div>
                    @endif
                </x-card>

                <!-- Active Quizzes (§9, T-6.4) -->
                <x-card :title="__('Available Quizzes & Online Papers')">
                    @if ($activeQuizzes->isEmpty())
                        <div class="p-6 text-center text-xs text-slate-500 dark:text-slate-400">
                            <p>{{ __('No online quizzes or papers are currently active.') }}</p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($activeQuizzes as $quiz)
                                <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $quiz->title }}</span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300">
                                                {{ $quiz->mode->label() }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ $quiz->schoolClass?->title ?? __('Institute Class') }}
                                            @if ($quiz->time_limit_minutes)
                                                &bull; {{ $quiz->time_limit_minutes }} {{ __('mins limit') }}
                                            @endif
                                            &bull; {{ $quiz->total_marks }} {{ __('Marks') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('student.quizzes.show', $quiz) }}" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500 shadow-xs transition-colors shrink-0">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                        </svg>
                                        <span>{{ __('Start Quiz') }}</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-card>
            </div>

            <!-- Right Sidebar: Submissions, Results & Resources (1 Col) -->
            <div class="space-y-6">
                <!-- Recent Assignment Submissions -->
                <x-card :title="__('Recent Submissions')">
                    @if ($recentSubmissions->isEmpty())
                        <div class="p-4 text-center text-xs text-slate-500 dark:text-slate-400">
                            <p>{{ __('No coursework submitted yet.') }}</p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($recentSubmissions as $submission)
                                <div class="p-3 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 text-xs space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-slate-900 dark:text-white truncate max-w-[160px]">
                                            {{ $submission->assignment?->title ?? __('Assignment') }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $submission->status->badgeClasses() }}">
                                            {{ $submission->status->label() }}
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                        <span>v{{ $submission->version }} &bull; {{ $submission->submitted_at->diffForHumans() }}</span>
                                        @if ($submission->marks !== null)
                                            <span class="font-bold text-emerald-600 dark:text-emerald-400">
                                                {{ $submission->marks }}/{{ $submission->assignment?->total_marks ?? 100 }}
                                            </span>
                                        @endif
                                    </div>
                                    @if ($submission->feedback)
                                        <p class="text-[10px] text-slate-600 dark:text-slate-300 italic pt-1 border-t border-slate-200/60 dark:border-slate-800">
                                            "{{ Str::limit($submission->feedback, 60) }}"
                                        </p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-card>

                <!-- Recent Quiz Attempts -->
                <x-card :title="__('Quiz Marks & Results')">
                    @if ($recentQuizAttempts->isEmpty())
                        <div class="p-4 text-center text-xs text-slate-500 dark:text-slate-400">
                            <p>{{ __('No completed quizzes yet.') }}</p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($recentQuizAttempts as $attempt)
                                <div class="p-3 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 text-xs space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-slate-900 dark:text-white truncate max-w-[160px]">
                                            {{ $attempt->quiz?->title ?? __('Quiz') }}
                                        </span>
                                        @if ($attempt->passed !== null)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $attempt->passed ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300' }}">
                                                {{ $attempt->passed ? __('Passed') : __('Not Passed') }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                                {{ __('Completed') }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                        <span>{{ __('Score') }}: <strong class="text-slate-800 dark:text-slate-200">{{ $attempt->score ?? 0 }}/{{ $attempt->total_marks ?? 0 }}</strong></span>
                                        <span class="font-bold text-brand-600 dark:text-brand-400">{{ round($attempt->percentage ?? 0) }}%</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-card>

                <!-- Campus Pass Instructions -->
                <x-card :title="__('Campus Attendance Station (§7.4)')">
                    <div class="space-y-2.5 text-xs text-slate-600 dark:text-slate-300">
                        <p>{{ __('Hold up your digital QR pass to the scanner upon arrival at your lecture hall or attendance station.') }}</p>
                        <div class="p-3 rounded-xl bg-brand-50/80 dark:bg-brand-950/40 border border-brand-200 dark:border-brand-800/80 text-brand-900 dark:text-brand-200 text-[11px] space-y-1">
                            <p class="font-bold">{{ __('Station Guidelines:') }}</p>
                            <ul class="list-disc list-inside space-y-0.5 text-brand-800 dark:text-brand-300">
                                <li>{{ __('Scan window opens 30 minutes before class start.') }}</li>
                                <li>{{ __('Lost or compromised cards can be revoked immediately in your profile.') }}</li>
                            </ul>
                        </div>
                        <button type="button" wire:click="openQrModal" class="w-full py-2 rounded-xl text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors shadow-xs">
                            {{ __('Show Full Screen QR Pass') }}
                        </button>
                    </div>
                </x-card>
            </div>
        </div>

        <!-- Enlarged Digital QR Pass Modal (§7.2, §7.3) -->
        @if ($showQrModal)
            <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                    <!-- Backdrop -->
                    <div wire:click="closeQrModal" class="fixed inset-0 bg-slate-900/80 backdrop-blur-sm transition-opacity"></div>

                    <!-- Modal Card -->
                    <div class="relative inline-block w-full max-w-sm p-6 overflow-hidden text-center align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 space-y-5">
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                            <span class="text-xs font-mono font-bold text-slate-400 uppercase tracking-wider">
                                {{ __('Attendance Pass') }}
                            </span>
                            <button type="button" wire:click="closeQrModal" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Card Body -->
                        <div class="space-y-3">
                            <div class="w-16 h-16 mx-auto rounded-2xl bg-brand-50 dark:bg-brand-950/60 border border-brand-200 dark:border-brand-800 flex items-center justify-center overflow-hidden shadow-inner">
                                @if ($student->photo_file_id && $student->photo)
                                    <img src="{{ route('files.download', $student->photo->uuid) }}" alt="{{ $student->full_name }}" class="w-full h-full object-cover" />
                                @else
                                    <span class="font-black text-xl text-brand-600 dark:text-brand-300">
                                        {{ strtoupper(substr($student->first_name, 0, 1)) }}{{ strtoupper(substr($student->last_name, 0, 1)) }}
                                    </span>
                                @endif
                            </div>
                            <div>
                                <h3 class="text-base font-black text-slate-900 dark:text-white">{{ $student->full_name }}</h3>
                                <p class="text-xs font-mono text-brand-600 dark:text-brand-400 mt-0.5">{{ $student->student_code }}</p>
                            </div>

                            <!-- High-Contrast Enlarged QR Code -->
                            <div class="p-4 bg-white rounded-2xl shadow-inner border border-slate-200 inline-block mx-auto">
                                <div class="w-52 h-52 [&>svg]:w-full [&>svg]:h-full">
                                    @if ($qrSvg)
                                        {!! $qrSvg !!}
                                    @else
                                        <div class="w-full h-full bg-slate-900 rounded-lg flex items-center justify-center text-white text-xs font-mono">
                                            {{ $student->student_code }}
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ __('Hold this screen up to the scanner at the Attendance Station or Printing Kiosk.') }}
                            </p>
                            @if ($student->activeToken)
                                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-[11px] font-mono text-slate-600 dark:text-slate-300">
                                    <span>Version {{ $student->activeToken->version }}</span>
                                    &bull;
                                    <span class="text-emerald-600 dark:text-emerald-400 font-bold">{{ __('Active') }}</span>
                                </div>
                            @endif
                        </div>

                        <!-- Footer -->
                        <div class="pt-2">
                            <button type="button" wire:click="closeQrModal" class="w-full py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm transition-colors">
                                {{ __('Done / Close') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif

    @if (! $hasStudentRecord || ! $student)
        <!-- Summary Charts Fallback When Profile Not Yet Linked -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-chart
                id="student-attendance-breakdown"
                type="doughnut"
                :title="__('My Attendance Summary')"
                :subtitle="__('Attendance metrics appear here once your student code is linked')"
                :labels="$charts['attendance_breakdown']['labels']"
                :datasets="$charts['attendance_breakdown']['datasets']"
            />

            <x-chart
                id="student-quiz-scores"
                type="line"
                :title="__('Recent Quiz Performance')"
                :subtitle="__('Quiz percentages appear here after your first completed quiz')"
                :labels="$charts['quiz_scores']['labels']"
                :datasets="$charts['quiz_scores']['datasets']"
            />
        </div>
    @endif
</div>
