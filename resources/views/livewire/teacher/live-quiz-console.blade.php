<div
    class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
    x-data="liveQuizConsoleTimer({
        runId: {{ $activeRun?->id ?? 'null' }},
        state: '{{ $activeRun?->state->value ?? 'none' }}',
        remainingSeconds: {{ (int) $remainingSeconds }},
        endsAtIso: {{ $endsAtIso ? "'".$endsAtIso."'" : 'null' }},
        serverNowIso: '{{ $serverNowIso }}'
    })"
    x-on:live-quiz-sync-timer.window="syncFromServer($event.detail)"
    @if ($activeRun !== null && $activeRun->isActive())
        wire:poll.5s="refreshRunState"
    @endif
>
    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $quiz->mode->badgeClass() }}">
                    {{ $quiz->mode->label() }}
                </span>
                @if ($activeRun !== null)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $activeRun->state->badgeClass() }}">
                        {{ $activeRun->state->label() }}
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        {{ __('Ready to Launch') }}
                    </span>
                @endif
            </div>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $quiz->title }} — {{ __('Live Classroom Console') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ $quiz->getAttachmentTargetLabel() }} · {{ $totalQuestions }} {{ __('question(s)') }} · {{ number_format($quiz->total_marks, 1) }} {{ __('marks') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('teacher.quizzes.index') }}"
                class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                {{ __('Back to Quiz Builder') }}
            </a>

            @if ($activeRun !== null && $activeRun->isClosed())
                <button
                    type="button"
                    wire:click="startNewRunSetup"
                    class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 transition cursor-pointer"
                >
                    {{ __('Prepare New Live Run') }}
                </button>
            @endif
        </div>
    </div>

    {{-- Feedback Banners --}}
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errorMessage !== '')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
            {{ $errorMessage }}
        </div>
    @endif

    {{-- Setup Form (No Active or Inspected Run) --}}
    @if ($activeRun === null)
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div>
                <h2 class="text-lg font-bold text-slate-900">{{ __('Configure Live Quiz Run') }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ __('Attach an optional class session for attendance check-in enforcement, choose the countdown duration, and open the lobby or start immediately.') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">{{ __('Class Session (Optional)') }}</label>
                    <select
                        wire:model.live="selectedSessionId"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-500 focus:ring-brand-500"
                    >
                        <option value="">{{ __('No session restriction') }}</option>
                        @foreach ($sessions as $session)
                            <option value="{{ $session->id }}">
                                {{ $session->title ?: $session->date->format('M j, Y') }} ({{ $session->starts_at }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">{{ __('Countdown (Minutes)') }}</label>
                    <input
                        type="number"
                        min="1"
                        max="240"
                        wire:model.live="durationMinutes"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-500 focus:ring-brand-500"
                    />
                </div>

                <div class="flex items-end pb-1">
                    <label class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 w-full cursor-pointer">
                        <input
                            type="checkbox"
                            wire:model.live="requireCheckin"
                            class="rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                        />
                        <span class="text-sm font-medium text-slate-800">{{ __('Restrict to checked-in students') }}</span>
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-slate-100">
                <button
                    type="button"
                    wire:click="openLobby"
                    class="inline-flex items-center justify-center rounded-xl bg-amber-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-amber-700 transition cursor-pointer"
                >
                    {{ __('Open Classroom Lobby') }}
                </button>

                <button
                    type="button"
                    wire:click="startImmediately"
                    class="inline-flex items-center justify-center rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 transition cursor-pointer"
                >
                    {{ __('Launch & Start Timer Now') }}
                </button>
            </div>
        </div>
    @else
        {{-- Active or Inspected Run Panel --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Live Timer & Run Control Deck --}}
            <div class="lg:col-span-2 bg-slate-900 text-white rounded-2xl border border-slate-800 p-6 shadow-xl space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-800 pb-5">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-widest text-slate-400">{{ __('Classroom Join Code') }}</span>
                        <div class="mt-1 flex items-center gap-3">
                            <span class="text-3xl font-black font-mono tracking-widest text-cyan-300">{{ $activeRun->join_code }}</span>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $activeRun->state->badgeClass() }}">
                                {{ $activeRun->state->label() }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($activeRun->classSession)
                                {{ __('Session') }}: {{ $activeRun->classSession->title ?: $activeRun->classSession->date->format('M j, Y') }}
                                · {{ $activeRun->require_checkin ? __('Checked-in students only') : __('All enrolled students') }}
                            @else
                                {{ $activeRun->require_checkin ? __('Check-in rule active when session linked') : __('Open to enrolled students') }}
                            @endif
                        </p>
                    </div>

                    <div class="bg-slate-950 rounded-2xl border border-slate-800 px-5 py-3 text-center min-w-[160px]">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            {{ $activeRun->isLobby() ? __('Configured Timer') : ($activeRun->isRunning() ? __('Time Remaining') : __('Final Status')) }}
                        </div>
                        <div
                            class="mt-1 text-3xl font-black font-mono {{ $activeRun->isRunning() ? 'text-emerald-400' : 'text-slate-200' }}"
                            x-text="formattedTime()"
                        >
                            {{ $remainingSeconds >= 3600 ? gmdate('H:i:s', $remainingSeconds) : gmdate('i:s', $remainingSeconds) }}
                        </div>
                    </div>
                </div>

                {{-- State Actions --}}
                <div class="flex flex-wrap items-center gap-3">
                    @if ($activeRun->isLobby())
                        <button
                            type="button"
                            wire:click="startRun"
                            class="inline-flex items-center justify-center rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-500 transition cursor-pointer"
                        >
                            {{ __('Start Live Quiz') }}
                        </button>

                        <button
                            type="button"
                            wire:click="stopRun"
                            class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-500 transition cursor-pointer"
                        >
                            {{ __('Cancel Lobby') }}
                        </button>
                    @elseif ($activeRun->isRunning())
                        <button
                            type="button"
                            wire:click="extendTimer(30)"
                            class="inline-flex items-center justify-center rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2 text-xs font-bold text-sky-300 hover:bg-slate-700 transition cursor-pointer"
                        >
                            +30s
                        </button>

                        <button
                            type="button"
                            wire:click="extendTimer(60)"
                            class="inline-flex items-center justify-center rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2 text-xs font-bold text-sky-300 hover:bg-slate-700 transition cursor-pointer"
                        >
                            +1m
                        </button>

                        <button
                            type="button"
                            wire:click="extendTimer(120)"
                            class="inline-flex items-center justify-center rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2 text-xs font-bold text-sky-300 hover:bg-slate-700 transition cursor-pointer"
                        >
                            +2m
                        </button>

                        <button
                            type="button"
                            wire:click="stopRun"
                            class="ml-auto inline-flex items-center justify-center rounded-xl bg-rose-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-rose-500 transition cursor-pointer"
                        >
                            {{ __('Stop Live Quiz') }}
                        </button>
                    @else
                        <div class="text-sm text-slate-300">
                            {{ __('Ended at') }}: <span class="font-mono">{{ $activeRun->ended_at?->format('Y-m-d H:i:s') ?? '—' }}</span>
                        </div>
                    @endif
                </div>

                {{-- Synchronized Question Pacing --}}
                @if ($totalQuestions > 0)
                    <div class="bg-slate-950/80 rounded-2xl border border-slate-800 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">
                                {{ __('Active Question Focus') }}: #{{ $activeRun->current_question }} / {{ $totalQuestions }}
                            </span>

                            @if ($activeRun->isActive())
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="previousQuestion"
                                        @disabled($activeRun->current_question <= 1)
                                        class="px-3 py-1 rounded-lg bg-slate-800 text-xs font-semibold text-slate-200 hover:bg-slate-700 disabled:opacity-40 cursor-pointer"
                                    >
                                        {{ __('Previous') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="nextQuestion"
                                        @disabled($activeRun->current_question >= $totalQuestions)
                                        class="px-3 py-1 rounded-lg bg-slate-800 text-xs font-semibold text-slate-200 hover:bg-slate-700 disabled:opacity-40 cursor-pointer"
                                    >
                                        {{ __('Next') }}
                                    </button>
                                </div>
                            @endif
                        </div>

                        @if ($currentQuizQuestion !== null && $currentQuizQuestion->question !== null)
                            <div class="rounded-xl bg-slate-900 border border-slate-800 p-4 space-y-2">
                                <div class="text-sm font-semibold text-white">
                                    {{ $currentQuizQuestion->question->question_text }}
                                </div>
                                @if ($currentQuizQuestion->question->options->isNotEmpty())
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-2">
                                        @foreach ($currentQuizQuestion->question->options as $idx => $option)
                                            <div class="rounded-lg border border-slate-800 bg-slate-950 px-3 py-2 text-xs text-slate-300 flex items-center justify-between">
                                                <span>{{ chr(65 + $idx) }}. {{ $option->option_text ?: __('Image option') }}</span>
                                                @if ($option->is_correct)
                                                    <span class="text-emerald-400 font-bold">{{ __('Correct') }}</span>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Classroom Roster & Live Metrics --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
                <h2 class="text-base font-bold text-slate-900">{{ __('Live Room Metrics') }}</h2>

                @if ($metrics !== null)
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-slate-500">{{ __('Enrolled') }}</p>
                            <p class="mt-1 text-xl font-bold text-slate-900">{{ $metrics['eligible_students'] }}</p>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-slate-500">{{ __('Checked-in') }}</p>
                            <p class="mt-1 text-xl font-bold text-indigo-700">{{ $metrics['checked_in_students'] }}</p>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-slate-500">{{ __('In Progress') }}</p>
                            <p class="mt-1 text-xl font-bold text-amber-700">{{ $metrics['in_progress_attempts'] }}</p>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-slate-500">{{ __('Submitted') }}</p>
                            <p class="mt-1 text-xl font-bold text-emerald-700">{{ $metrics['completed_attempts'] }}</p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase text-slate-600">{{ __('Average Score') }}</span>
                        <span class="text-lg font-bold text-slate-900">
                            {{ $metrics['average_percentage'] !== null ? number_format($metrics['average_percentage'], 1).'%' : '—' }}
                        </span>
                    </div>
                @endif

                <div class="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900">
                    <span class="font-semibold">{{ __('Reverb Channel') }}:</span>
                    <code class="font-mono">private-live-quiz.{{ $activeRun->id }}</code>
                </div>
            </div>
        </div>

        {{-- Instant Auto-Marked Results & Question Breakdown (§7.8, T-12.3) --}}
        @if ($runResults !== null)
            @php
                $resSummary = $runResults['summary'];
                $studentRows = $runResults['student_results'];
                $questionRows = $runResults['question_breakdown'];
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">{{ __('Instant Auto-Marked Results') }}</h2>
                        <div class="mt-1 flex flex-wrap items-center gap-3 text-xs text-slate-600">
                            <span><strong>{{ $resSummary['submitted_count'] }}</strong> {{ __('graded') }}</span>
                            <span>·</span>
                            <span>{{ __('Avg') }}: <strong>{{ number_format($resSummary['average_score'], 1) }} / {{ number_format($resSummary['total_marks'], 1) }} ({{ number_format($resSummary['average_percentage'], 1) }}%)</strong></span>
                            <span>·</span>
                            <span>{{ __('Pass Rate') }}: <strong>{{ number_format($resSummary['pass_rate'], 1) }}%</strong></span>
                            <span>·</span>
                            <span>{{ __('High Score') }}: <strong>{{ number_format($resSummary['highest_score'], 1) }}</strong></span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="inline-flex rounded-xl bg-slate-200/70 p-1">
                            <button
                                type="button"
                                wire:click="setResultsTab('leaderboard')"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $resultsTab === 'leaderboard' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                {{ __('Student Leaderboard') }}
                            </button>
                            <button
                                type="button"
                                wire:click="setResultsTab('questions')"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $resultsTab === 'questions' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                {{ __('Question Accuracy') }}
                            </button>
                        </div>

                        <button
                            type="button"
                            wire:click="exportResultsCsv"
                            class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer"
                        >
                            {{ __('Export Run CSV') }}
                        </button>
                    </div>
                </div>

                @if ($resultsTab === 'leaderboard')
                    <div class="px-5 py-3 border-b border-slate-100 bg-white flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="resultsSearch"
                            placeholder="{{ __('Filter students by name or code...') }}"
                            class="w-full sm:w-72 rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
                        />
                        <span class="text-xs text-slate-500">
                            {{ __('Showing :count participant(s)', ['count' => $studentRows->count()]) }}
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">{{ __('Rank') }}</th>
                                    <th class="px-4 py-3 text-left font-semibold">{{ __('Student') }}</th>
                                    <th class="px-4 py-3 text-left font-semibold">{{ __('Status') }}</th>
                                    <th class="px-4 py-3 text-right font-semibold">{{ __('Correct') }}</th>
                                    <th class="px-4 py-3 text-right font-semibold">{{ __('Score') }}</th>
                                    <th class="px-4 py-3 text-right font-semibold">{{ __('Outcome') }}</th>
                                    <th class="px-4 py-3 text-right font-semibold">{{ __('Time') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse ($studentRows as $row)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-3 font-mono font-bold text-slate-700">
                                            {{ $row['rank'] !== null ? '#'.$row['rank'] : '—' }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-slate-900">{{ $row['student_name'] }}</div>
                                            <div class="text-xs font-mono text-slate-500">{{ $row['student_code'] }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            @php
                                                $rowStatusBadge = $row['status'] === 'in_progress'
                                                    ? 'bg-amber-100 text-amber-800'
                                                    : ($row['status'] === 'timed_out' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800');
                                            @endphp
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $rowStatusBadge }}">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right font-mono text-slate-700">
                                            @if ($row['status'] === 'in_progress')
                                                {{ $row['answered_count'] }} {{ __('ans') }}
                                            @else
                                                {{ $row['correct_count'] }} / {{ $totalQuestions }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">
                                            @if ($row['status'] === 'in_progress')
                                                —
                                            @else
                                                {{ number_format($row['score'], 1) }} / {{ number_format($row['total_marks'], 1) }}
                                                <span class="text-xs font-normal text-slate-500">({{ number_format($row['percentage'], 1) }}%)</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            @if ($row['status'] === 'in_progress')
                                                <span class="text-xs text-slate-400">{{ __('Live') }}</span>
                                            @elseif ($row['passed'])
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">{{ __('Passed') }}</span>
                                            @else
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">{{ __('Needs Review') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right font-mono text-xs text-slate-600">
                                            {{ $row['status'] === 'in_progress' ? '—' : $row['time_spent_seconds'].'s' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-8 text-center text-sm text-slate-500">
                                            {{ __('No student responses recorded in this live run yet.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-5 space-y-4">
                        @forelse ($questionRows as $qRow)
                            <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                    <div>
                                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">
                                            Q{{ $qRow['order_position'] }} · {{ $qRow['type_label'] }} · {{ number_format($qRow['max_marks'], 1) }} {{ __('marks') }}
                                        </span>
                                        <h3 class="text-sm font-bold text-slate-900 mt-0.5">{{ $qRow['question_text'] }}</h3>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <div class="text-base font-black text-indigo-700">{{ number_format($qRow['accuracy_percentage'], 1) }}% {{ __('accuracy') }}</div>
                                        <div class="text-xs text-slate-500">
                                            {{ $qRow['correct_count'] }} / {{ $qRow['graded_responses_count'] }} {{ __('correct') }}
                                            @if ($qRow['live_answers_count'] > $qRow['graded_responses_count'])
                                                ({{ $qRow['live_answers_count'] }} {{ __('live saved') }})
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                @if (! empty($qRow['options_distribution']))
                                    <div class="space-y-2 pt-1">
                                        @foreach ($qRow['options_distribution'] as $optIndex => $optDist)
                                            <div class="space-y-1">
                                                <div class="flex items-center justify-between text-xs">
                                                    <span class="font-medium {{ $optDist['is_correct'] ? 'text-emerald-800 font-bold' : 'text-slate-700' }}">
                                                        {{ chr(65 + $optIndex) }}. {{ $optDist['option_text'] }}
                                                        @if ($optDist['is_correct'])
                                                            ✓
                                                        @endif
                                                    </span>
                                                    <span class="font-mono text-slate-600">
                                                        {{ $optDist['chosen_count'] }} ({{ number_format($optDist['percentage'], 1) }}%)
                                                    </span>
                                                </div>
                                                <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                                                    <div
                                                        class="h-full rounded-full {{ $optDist['is_correct'] ? 'bg-emerald-500' : 'bg-slate-400' }}"
                                                        style="width: {{ min(100, max(0, $optDist['percentage'])) }}%"
                                                    ></div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="text-center text-sm text-slate-500 py-6">
                                {{ __('No questions found for this quiz.') }}
                            </div>
                        @endforelse
                    </div>
                @endif
            </div>
        @endif
    @endif

    {{-- Recent Live Runs History --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50">
            <h2 class="text-sm font-bold text-slate-800">{{ __('Recent Live Quiz Runs') }}</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">{{ __('Join Code') }}</th>
                        <th class="px-4 py-3 text-left font-semibold">{{ __('State') }}</th>
                        <th class="px-4 py-3 text-left font-semibold">{{ __('Session') }}</th>
                        <th class="px-4 py-3 text-left font-semibold">{{ __('Started At') }}</th>
                        <th class="px-4 py-3 text-left font-semibold">{{ __('Ended At') }}</th>
                        <th class="px-4 py-3 text-right font-semibold">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($recentRuns as $runItem)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $runItem->join_code }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $runItem->state->badgeClass() }}">
                                    {{ $runItem->state->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700">
                                {{ $runItem->classSession?->title ?: ($runItem->classSession?->date?->format('M j, Y') ?? '—') }}
                            </td>
                            <td class="px-4 py-3 text-xs font-mono text-slate-600">
                                {{ $runItem->started_at?->format('Y-m-d H:i:s') ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-xs font-mono text-slate-600">
                                {{ $runItem->ended_at?->format('Y-m-d H:i:s') ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button
                                    type="button"
                                    wire:click="inspectRun({{ $runItem->id }})"
                                    class="text-xs font-semibold text-brand-600 hover:text-brand-800 cursor-pointer"
                                >
                                    {{ __('Inspect') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">
                                {{ __('No live quiz runs have been launched for this quiz yet.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@script
<script>
    Alpine.data('liveQuizConsoleTimer', (initial) => ({
        runId: initial.runId,
        state: initial.state,
        remainingSeconds: initial.remainingSeconds || 0,
        endsAtMs: initial.endsAtIso ? Date.parse(initial.endsAtIso) : null,
        serverClockOffsetMs: initial.serverNowIso ? (Date.parse(initial.serverNowIso) - Date.now()) : 0,
        intervalHandle: null,
        subscribedChannel: null,

        init() {
            this.startTick();
            this.subscribeReverb();
        },

        destroy() {
            if (this.intervalHandle) {
                clearInterval(this.intervalHandle);
            }
            if (this.subscribedChannel && window.Echo) {
                window.Echo.leave('live-quiz.' + this.subscribedChannel);
            }
        },

        syncFromServer(detail) {
            const previousRunId = this.runId;
            this.runId = detail.runId;
            this.state = detail.state;
            this.endsAtMs = detail.endsAtIso ? Date.parse(detail.endsAtIso) : null;
            this.serverClockOffsetMs = detail.serverNowIso ? (Date.parse(detail.serverNowIso) - Date.now()) : 0;
            this.remainingSeconds = detail.remainingSeconds ?? 0;

            if (previousRunId !== this.runId) {
                this.subscribeReverb();
            }
        },

        startTick() {
            if (this.intervalHandle) {
                clearInterval(this.intervalHandle);
            }

            this.intervalHandle = setInterval(() => {
                if (this.state !== 'running' || !this.endsAtMs) {
                    return;
                }

                const approxServerNow = Date.now() + this.serverClockOffsetMs;
                const diffSeconds = Math.max(0, Math.floor((this.endsAtMs - approxServerNow) / 1000));
                this.remainingSeconds = diffSeconds;

                if (diffSeconds <= 0) {
                    this.state = 'closing';
                    this.$wire.checkTimerExpiration();
                }
            }, 1000);
        },

        subscribeReverb() {
            if (!window.Echo || !this.runId) {
                return;
            }

            if (this.subscribedChannel && this.subscribedChannel !== this.runId) {
                window.Echo.leave('live-quiz.' + this.subscribedChannel);
            }

            if (this.subscribedChannel === this.runId) {
                return;
            }

            this.subscribedChannel = this.runId;
            window.Echo.private('live-quiz.' + this.runId)
                .listen('.live-quiz.started', () => this.$wire.refreshRunState())
                .listen('.live-quiz.timer_updated', () => this.$wire.refreshRunState())
                .listen('.live-quiz.question_changed', () => this.$wire.refreshRunState())
                .listen('.live-quiz.submission_recorded', () => this.$wire.refreshRunState())
                .listen('.live-quiz.stopped', () => this.$wire.refreshRunState());
        },

        formattedTime() {
            const total = Math.max(0, Number(this.remainingSeconds) || 0);
            const hrs = Math.floor(total / 3600);
            const mins = Math.floor((total % 3600) / 60);
            const secs = total % 60;
            const pad = (v) => String(v).padStart(2, '0');
            return hrs > 0 ? `${pad(hrs)}:${pad(mins)}:${pad(secs)}` : `${pad(mins)}:${pad(secs)}`;
        }
    }));
</script>
@endscript
