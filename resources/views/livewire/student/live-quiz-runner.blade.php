<div
    class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
    x-data="studentLiveQuizController({
        runId: {{ $currentRun?->id ?? 'null' }},
        state: '{{ $currentRun?->state->value ?? 'none' }}',
        remainingSeconds: {{ (int) $remainingSeconds }},
        endsAtIso: {{ $endsAtIso ? "'".$endsAtIso."'" : 'null' }},
        serverNowIso: '{{ $serverNowIso }}'
    })"
    x-on:student-live-quiz-sync.window="syncFromServer($event.detail)"
    @if ($currentRun !== null && $currentRun->isActive())
        wire:poll.3s="syncRunState"
    @endif
>
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('In-Class Live Quiz') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Join your lecturer’s synchronized classroom MCQ run and answer on your device (§7.8).') }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if ($currentRun !== null)
                <button
                    type="button"
                    wire:click="backToDirectory"
                    class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer"
                >
                    {{ __('All Live Runs') }}
                </button>
            @endif

            <a
                href="{{ route('student.dashboard') }}"
                class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                {{ __('Dashboard') }}
            </a>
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

    @if ($student === null)
        <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center text-sm text-amber-800">
            {{ __('No student record is linked to your user account.') }}
        </div>
    @elseif ($currentRun === null)
        {{-- Join by Classroom Code + Available Active Class Runs --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h2 class="text-base font-bold text-slate-900">{{ __('Join With Classroom Code') }}</h2>
            <form wire:submit.prevent="joinByCode" class="flex flex-col sm:flex-row gap-3">
                <input
                    type="text"
                    wire:model="joinCodeInput"
                    placeholder="{{ __('Enter 6-character code (e.g. QZ7K9M)...') }}"
                    class="flex-1 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-mono uppercase tracking-widest focus:border-brand-500 focus:ring-brand-500"
                />
                <button
                    type="submit"
                    class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700 transition cursor-pointer"
                >
                    {{ __('Join Live Quiz') }}
                </button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50">
                <h2 class="text-sm font-bold text-slate-800">{{ __('Active Classrooms for Your Classes') }}</h2>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($activeRuns as $listedRun)
                    @php
                        $rowEval = $eligibilityMap[$listedRun->id] ?? null;
                    @endphp
                    <div class="p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-slate-900 text-cyan-300">
                                    {{ $listedRun->join_code }}
                                </span>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $listedRun->state->badgeClass() }}">
                                    {{ $listedRun->state->label() }}
                                </span>
                                @if ($rowEval !== null && $rowEval['requires_checkin'])
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $rowEval['is_checked_in'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $rowEval['is_checked_in'] ? __('Checked In') : __('Check-In Required') }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-base font-bold text-slate-900">
                                {{ $listedRun->quiz?->title ?? __('Live Quiz') }}
                            </div>
                            <div class="text-xs text-slate-500">
                                {{ $listedRun->schoolClass?->title ?? __('Class Quiz') }}
                                @if ($listedRun->classSession)
                                    · {{ $listedRun->classSession->title ?: $listedRun->classSession->date->format('M j, Y') }}
                                @endif
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="selectRun({{ $listedRun->id }})"
                            class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2 text-sm font-bold text-white hover:bg-brand-700 transition cursor-pointer shrink-0"
                        >
                            {{ __('Enter Room') }}
                        </button>
                    </div>
                @empty
                    <div class="p-8 text-center text-sm text-slate-500">
                        {{ __('There are no open live quiz lobbies or active quizzes for your classes right now.') }}
                    </div>
                @endforelse
            </div>
        </div>
    @else
        {{-- Selected Live Quiz Run Workspace --}}
        <div class="bg-slate-900 text-white rounded-2xl border border-slate-800 p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-lg">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-slate-800 text-cyan-300">
                        {{ $currentRun->join_code }}
                    </span>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $currentRun->state->badgeClass() }}">
                        {{ $currentRun->state->label() }}
                    </span>
                    @if ($currentRun->isRunning())
                        <span class="text-xs font-semibold text-amber-300">
                            {{ __('Lecturer on Q#:num', ['num' => $currentRun->current_question]) }}
                        </span>
                    @endif
                </div>
                <h2 class="mt-1.5 text-lg font-bold text-white">{{ $currentRun->quiz?->title ?? __('Live Quiz') }}</h2>
                <p class="text-xs text-slate-400">
                    {{ $currentRun->schoolClass?->title ?? '' }}
                    @if ($currentRun->classSession)
                        · {{ $currentRun->classSession->title ?: $currentRun->classSession->date->format('M j, Y') }}
                    @endif
                </p>
            </div>

            <div class="bg-slate-950 rounded-xl border border-slate-800 px-4 py-2.5 text-center min-w-[140px]">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                    {{ $currentRun->isRunning() ? __('Time Remaining') : __('Status') }}
                </div>
                <div class="mt-0.5 text-2xl font-black font-mono text-emerald-400" x-text="formattedTime()">
                    {{ $remainingSeconds >= 3600 ? gmdate('H:i:s', $remainingSeconds) : gmdate('i:s', $remainingSeconds) }}
                </div>
            </div>
        </div>

        {{-- Check-In / Enrollment Block --}}
        @if ($eligibility !== null && ! $eligibility['eligible'] && $attempt === null)
            <div class="bg-white rounded-2xl border border-rose-200 p-8 text-center space-y-3 shadow-sm">
                <div class="text-3xl">🔒</div>
                <h3 class="text-lg font-bold text-slate-900">{{ __('Entry Restricted') }}</h3>
                <p class="max-w-md mx-auto text-sm text-slate-600">{{ $eligibility['message'] }}</p>
                @if ($eligibility['reason'] === 'checkin_required')
                    <div class="pt-2">
                        <a
                            href="{{ route('student.dashboard') }}"
                            class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white hover:bg-brand-700 transition"
                        >
                            {{ __('Open My QR Attendance Pass') }}
                        </a>
                    </div>
                @endif
            </div>
        @elseif ($attempt !== null && $attempt->isFinished())
            {{-- Immediate Auto-Marked Live Results (§7.8) --}}
            @php
                $canShowAnswers = $currentRun->quiz !== null && $currentRun->quiz->canShowAnswersToUser(auth()->user());
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                            {{ $attempt->status === \App\Enums\QuizAttemptStatus::TimedOut ? __('Time Ended — Auto-Marked') : __('Submitted — Auto-Marked') }}
                        </span>
                        <h3 class="mt-2 text-xl font-bold text-slate-900">{{ __('Your Live Quiz Score') }}</h3>
                    </div>

                    <div class="text-right">
                        <div class="text-3xl font-black text-indigo-700">
                            {{ number_format((float) ($attempt->score ?? 0), 1) }} / {{ number_format((float) ($attempt->total_marks ?? 0), 1) }}
                        </div>
                        <div class="text-sm font-semibold {{ ($attempt->passed ?? false) ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ number_format((float) ($attempt->percentage ?? 0), 1) }}% · {{ ($attempt->passed ?? false) ? __('Passed') : __('Completed') }}
                        </div>
                    </div>
                </div>

                @if ($canShowAnswers && $questions->isNotEmpty())
                    <div class="space-y-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('Question Review') }}</h4>
                        @foreach ($questions as $qIndex => $q)
                            @php
                                $ans = $answersByQuestion[$q->id] ?? null;
                            @endphp
                            <div class="rounded-xl border border-slate-200 p-4 space-y-1.5">
                                <div class="flex items-start justify-between gap-3">
                                    <span class="text-sm font-semibold text-slate-900">
                                        Q{{ $qIndex + 1 }}. {{ $q->question_text }}
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold shrink-0 {{ ($ans?->is_correct ?? false) ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ ($ans?->is_correct ?? false) ? __('Correct') : __('Incorrect') }}
                                        ({{ number_format((float) ($ans?->marks_awarded ?? 0), 1) }})
                                    </span>
                                </div>
                                @if ($q->explanation)
                                    <p class="text-xs text-slate-600">{{ $q->explanation }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @elseif ($currentRun->isLobby())
            {{-- Waiting Room (Lobby State) --}}
            <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center space-y-3 shadow-sm">
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-amber-100 text-amber-700 text-2xl">
                    ⏳
                </div>
                <h3 class="text-lg font-bold text-slate-900">{{ __('Waiting for Lecturer to Start') }}</h3>
                <p class="max-w-md mx-auto text-sm text-slate-600">
                    {{ __('You are checked in and ready in the lobby. Questions will appear automatically as soon as your lecturer starts the timer.') }}
                </p>
            </div>
        @elseif ($currentRun->isRunning() && $attempt !== null && $currentQuestion !== null)
            {{-- Synchronized Live Answering Interface --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
                {{-- Question Pills --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach ($questions as $qIdx => $qItem)
                            @php
                                $hasAns = isset($answersByQuestion[$qItem->id]);
                                $isCurrent = $qIdx === $activeQuestionIndex;
                            @endphp
                            <button
                                type="button"
                                wire:click="goToQuestion({{ $qIdx }})"
                                class="w-8 h-8 rounded-lg text-xs font-bold transition cursor-pointer {{ $isCurrent ? 'bg-brand-600 text-white shadow-sm' : ($hasAns ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200') }}"
                            >
                                {{ $qIdx + 1 }}
                            </button>
                        @endforeach
                    </div>

                    <span class="text-xs font-semibold text-slate-500">
                        {{ __('Question :cur of :tot', ['cur' => $activeQuestionIndex + 1, 'tot' => $questions->count()]) }}
                    </span>
                </div>

                {{-- Question Stem --}}
                <div class="space-y-3">
                    <h3 class="text-lg font-bold text-slate-900">
                        {{ $currentQuestion->question_text }}
                    </h3>

                    @if (in_array($currentQuestion->type, [\App\Enums\QuestionType::SingleChoice, \App\Enums\QuestionType::TrueFalse, \App\Enums\QuestionType::PictureChoice], true))
                        <div class="space-y-2.5 pt-2">
                            @foreach ($currentOptions as $optIdx => $option)
                                @php
                                    $isSelected = $selectedOptionId === $option->id;
                                @endphp
                                <button
                                    type="button"
                                    wire:click="selectSingleOption({{ $option->id }})"
                                    class="w-full text-left rounded-xl border p-4 transition flex items-center gap-3 cursor-pointer {{ $isSelected ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-500/20' : 'border-slate-200 bg-white hover:bg-slate-50' }}"
                                >
                                    <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 {{ $isSelected ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ chr(65 + $optIdx) }}
                                    </span>
                                    <span class="text-sm font-medium text-slate-900">
                                        {{ $option->option_text ?: __('Image Option') }}
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @elseif ($currentQuestion->type === \App\Enums\QuestionType::MultipleChoice)
                        <div class="space-y-2.5 pt-2">
                            @foreach ($currentOptions as $optIdx => $option)
                                @php
                                    $isChecked = in_array($option->id, $selectedOptionIds, true);
                                @endphp
                                <button
                                    type="button"
                                    wire:click="toggleMultipleOption({{ $option->id }})"
                                    class="w-full text-left rounded-xl border p-4 transition flex items-center gap-3 cursor-pointer {{ $isChecked ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-500/20' : 'border-slate-200 bg-white hover:bg-slate-50' }}"
                                >
                                    <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 {{ $isChecked ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $isChecked ? '✓' : chr(65 + $optIdx) }}
                                    </span>
                                    <span class="text-sm font-medium text-slate-900">
                                        {{ $option->option_text ?: __('Image Option') }}
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div class="space-y-3 pt-2">
                            <input
                                type="text"
                                wire:model="textAnswer"
                                wire:change="saveTextAnswer"
                                placeholder="{{ __('Type your answer...') }}"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                            <button
                                type="button"
                                wire:click="saveTextAnswer"
                                class="rounded-xl border border-slate-300 bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                {{ __('Save Answer') }}
                            </button>
                        </div>
                    @endif
                </div>

                {{-- Footer Navigation & Instant Submit --}}
                <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="previousQuestion"
                            @disabled($activeQuestionIndex <= 0)
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
                        >
                            {{ __('Previous') }}
                        </button>
                        <button
                            type="button"
                            wire:click="nextQuestion"
                            @disabled($activeQuestionIndex >= $questions->count() - 1)
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
                        >
                            {{ __('Next') }}
                        </button>
                    </div>

                    <button
                        type="button"
                        wire:click="submitAttempt"
                        class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 transition cursor-pointer"
                    >
                        {{ __('Submit Live Quiz') }}
                    </button>
                </div>
            </div>
        @endif
    @endif
</div>

@script
<script>
    Alpine.data('studentLiveQuizController', (initial) => ({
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
            const prev = this.runId;
            this.runId = detail.runId;
            this.state = detail.state;
            this.endsAtMs = detail.endsAtIso ? Date.parse(detail.endsAtIso) : null;
            this.serverClockOffsetMs = detail.serverNowIso ? (Date.parse(detail.serverNowIso) - Date.now()) : 0;
            this.remainingSeconds = detail.remainingSeconds ?? 0;

            if (prev !== this.runId) {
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
                const approxNow = Date.now() + this.serverClockOffsetMs;
                const diff = Math.max(0, Math.floor((this.endsAtMs - approxNow) / 1000));
                this.remainingSeconds = diff;

                if (diff <= 0) {
                    this.state = 'closed';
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
                .listen('.live-quiz.started', () => this.$wire.syncRunState())
                .listen('.live-quiz.timer_updated', () => this.$wire.syncRunState())
                .listen('.live-quiz.question_changed', () => this.$wire.syncRunState())
                .listen('.live-quiz.stopped', () => this.$wire.syncRunState());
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
