<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LiveQuizRunState;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\RoleName;
use App\Events\LiveQuizLobbyOpened;
use App\Events\LiveQuizQuestionChanged;
use App\Events\LiveQuizStarted;
use App\Events\LiveQuizStopped;
use App\Events\LiveQuizSubmissionRecorded;
use App\Events\LiveQuizTimerUpdated;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\LiveQuizRun;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LiveQuizRunService
{
    public function __construct(
        private QuizGrader $quizGrader,
    ) {}

    /**
     * Open a live quiz lobby for a lecturer's published quiz (optionally linked to a class session) (§7.8).
     *
     * @throws AuthorizationException
     */
    public function openLobby(
        Quiz $quiz,
        User $lecturer,
        ?ClassSession $session = null,
        ?int $durationSeconds = null,
        ?bool $requireCheckin = null,
    ): LiveQuizRun {
        $this->guardLecturerForQuiz($quiz, $lecturer);

        if (! $quiz->isPublished()) {
            throw new InvalidArgumentException(__('Only published quizzes can be launched as live sessions.'));
        }

        if ($quiz->quizQuestions()->count() === 0) {
            throw new InvalidArgumentException(__('Add at least one question before opening a live quiz run.'));
        }

        $institutionId = (int) $quiz->institution_id;

        $targetSession = $session;
        if ($targetSession === null && $quiz->class_session_id !== null) {
            $targetSession = ClassSession::withoutGlobalScope(InstitutionScope::class)
                ->find($quiz->class_session_id);
        }

        if ($targetSession !== null) {
            if ((int) $targetSession->institution_id !== $institutionId) {
                throw new InvalidArgumentException(__('The selected session belongs to a different institution.'));
            }
            if ($quiz->class_id !== null && (int) $targetSession->class_id !== (int) $quiz->class_id) {
                throw new InvalidArgumentException(__('The selected session does not belong to the quiz class.'));
            }
        }

        $effectiveClassId = $quiz->class_id ?? $targetSession?->class_id;
        $effectiveDuration = $durationSeconds !== null
            ? $this->validateDuration($durationSeconds)
            : max(60, (int) ($quiz->time_limit_minutes ?? 10) * 60);

        $effectiveRequireCheckin = $requireCheckin
            ?? (bool) portal_setting('quiz.live.require_checkin', true);

        $run = DB::transaction(function () use (
            $institutionId,
            $quiz,
            $lecturer,
            $effectiveClassId,
            $targetSession,
            $effectiveDuration,
            $effectiveRequireCheckin,
        ): LiveQuizRun {
            // Auto-close any expired running run on this quiz before checking conflicts
            $expiredRuns = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('quiz_id', $quiz->id)
                ->where('state', LiveQuizRunState::Running->value)
                ->whereNotNull('ends_at')
                ->where('ends_at', '<=', now())
                ->lockForUpdate()
                ->get();

            foreach ($expiredRuns as $expired) {
                $this->closeLockedRun($expired, null, 'timer_expired');
            }

            $activeExists = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('quiz_id', $quiz->id)
                ->whereIn('state', [LiveQuizRunState::Lobby->value, LiveQuizRunState::Running->value])
                ->exists();

            if ($activeExists) {
                throw new InvalidArgumentException(__('An active live quiz run is already open for this quiz.'));
            }

            $joinCode = $this->generateUniqueJoinCode($institutionId);

            return LiveQuizRun::create([
                'institution_id' => $institutionId,
                'quiz_id' => $quiz->id,
                'class_id' => $effectiveClassId,
                'class_session_id' => $targetSession?->id,
                'started_by' => $lecturer->id,
                'state' => LiveQuizRunState::Lobby,
                'join_code' => $joinCode,
                'duration_seconds' => $effectiveDuration,
                'require_checkin' => $effectiveRequireCheckin,
                'current_question' => 1,
                'opened_at' => now(),
                'settings' => [
                    'question_count' => $quiz->quizQuestions()->count(),
                ],
            ]);
        });

        audit(
            'quiz.live.lobby_opened',
            "Opened live quiz lobby {$run->join_code} for '{$quiz->title}'",
            $run,
            [
                'quiz_id' => $quiz->id,
                'class_session_id' => $run->class_session_id,
                'duration_seconds' => $run->duration_seconds,
                'require_checkin' => $run->require_checkin,
            ],
            $lecturer,
        );

        LiveQuizLobbyOpened::dispatch($run);

        return $run;
    }

    /**
     * Transition a lobby live run into the running countdown state and broadcast via Reverb (§7.8).
     *
     * @throws AuthorizationException
     */
    public function startRun(LiveQuizRun $run, User $lecturer, ?int $durationSeconds = null): LiveQuizRun
    {
        $this->guardLecturerForRun($run, $lecturer);

        $started = DB::transaction(function () use ($run, $durationSeconds): LiveQuizRun {
            /** @var LiveQuizRun $locked */
            $locked = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->lockForUpdate()
                ->findOrFail($run->id);

            if (! $locked->isLobby()) {
                throw new InvalidArgumentException(__('Only a run in the lobby state can be started.'));
            }

            $effectiveDuration = $durationSeconds !== null
                ? $this->validateDuration($durationSeconds)
                : max(10, (int) $locked->duration_seconds);

            $now = now();
            $locked->update([
                'state' => LiveQuizRunState::Running,
                'duration_seconds' => $effectiveDuration,
                'started_at' => $now,
                'ends_at' => $now->copy()->addSeconds($effectiveDuration),
                'current_question' => max(1, (int) $locked->current_question),
            ]);

            return $locked->fresh() ?? $locked;
        });

        audit(
            'quiz.live.started',
            "Started live quiz run {$started->join_code} ({$started->duration_seconds}s countdown)",
            $started,
            [
                'quiz_id' => $started->quiz_id,
                'ends_at' => $started->ends_at?->toIso8601String(),
                'duration_seconds' => $started->duration_seconds,
            ],
            $lecturer,
        );

        LiveQuizStarted::dispatch($started);

        return $started;
    }

    /**
     * Convenience action to open lobby and immediately start countdown (§7.8).
     *
     * @throws AuthorizationException
     */
    public function launchImmediate(
        Quiz $quiz,
        User $lecturer,
        ?ClassSession $session = null,
        ?int $durationSeconds = null,
        ?bool $requireCheckin = null,
    ): LiveQuizRun {
        $lobby = $this->openLobby($quiz, $lecturer, $session, $durationSeconds, $requireCheckin);

        return $this->startRun($lobby, $lecturer);
    }

    /**
     * Synchronize question pacing index across classroom devices via Reverb (§7.8).
     *
     * @throws AuthorizationException
     */
    public function setCurrentQuestion(LiveQuizRun $run, User $lecturer, int $questionNumber): LiveQuizRun
    {
        $this->guardLecturerForRun($run, $lecturer);

        $updated = DB::transaction(function () use ($run, $questionNumber): array {
            /** @var LiveQuizRun $locked */
            $locked = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->lockForUpdate()
                ->findOrFail($run->id);

            if (! $locked->isActive()) {
                throw new InvalidArgumentException(__('Cannot change question on a closed live quiz run.'));
            }

            /** @var Quiz|null $quiz */
            $quiz = $locked->quiz()->withoutGlobalScope(InstitutionScope::class)->first();
            $totalQuestions = max(1, $quiz !== null ? $quiz->quizQuestions()->count() : 1);
            $clamped = max(1, min($totalQuestions, $questionNumber));

            $locked->update([
                'current_question' => $clamped,
            ]);

            return [$locked->fresh() ?? $locked, $totalQuestions];
        });

        /** @var LiveQuizRun $savedRun */
        /** @var int $totalQuestions */
        [$savedRun, $totalQuestions] = $updated;

        LiveQuizQuestionChanged::dispatch($savedRun, $totalQuestions);

        return $savedRun;
    }

    /**
     * Extend the active countdown timer and broadcast the updated deadline (§7.8).
     *
     * @throws AuthorizationException
     */
    public function extendTimer(LiveQuizRun $run, User $lecturer, int $additionalSeconds): LiveQuizRun
    {
        $this->guardLecturerForRun($run, $lecturer);

        if ($additionalSeconds < 5 || $additionalSeconds > 3600) {
            throw new InvalidArgumentException(__('Timer extensions must be between 5 seconds and 1 hour.'));
        }

        $extended = DB::transaction(function () use ($run, $additionalSeconds): LiveQuizRun {
            /** @var LiveQuizRun $locked */
            $locked = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->lockForUpdate()
                ->findOrFail($run->id);

            if (! $locked->isRunning()) {
                throw new InvalidArgumentException(__('Timer can only be extended while the live quiz run is active.'));
            }

            if ($locked->isExpired()) {
                throw new InvalidArgumentException(__('This live quiz timer has already expired.'));
            }

            $baseEnd = $locked->ends_at !== null && $locked->ends_at->isFuture()
                ? $locked->ends_at
                : now();

            $locked->update([
                'duration_seconds' => (int) $locked->duration_seconds + $additionalSeconds,
                'ends_at' => $baseEnd->copy()->addSeconds($additionalSeconds),
            ]);

            return $locked->fresh() ?? $locked;
        });

        audit(
            'quiz.live.timer_extended',
            "Extended live quiz run {$extended->join_code} timer by {$additionalSeconds}s",
            $extended,
            [
                'added_seconds' => $additionalSeconds,
                'ends_at' => $extended->ends_at?->toIso8601String(),
            ],
            $lecturer,
        );

        LiveQuizTimerUpdated::dispatch($extended, $additionalSeconds);

        return $extended;
    }

    /**
     * Stop/close a live quiz run, finalize in-progress attempts, and broadcast closure via Reverb (§7.8).
     *
     * @throws AuthorizationException
     */
    public function stopRun(LiveQuizRun $run, ?User $lecturer = null, string $reason = 'stopped_by_lecturer'): LiveQuizRun
    {
        if ($lecturer !== null) {
            $this->guardLecturerForRun($run, $lecturer);
        }

        $result = DB::transaction(function () use ($run, $lecturer, $reason): array {
            /** @var LiveQuizRun $locked */
            $locked = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->lockForUpdate()
                ->findOrFail($run->id);

            if ($locked->isClosed()) {
                return [$locked, false];
            }

            $closed = $this->closeLockedRun($locked, $lecturer, $reason);

            return [$closed, true];
        });

        /** @var LiveQuizRun $closedRun */
        /** @var bool $transitioned */
        [$closedRun, $transitioned] = $result;

        if ($transitioned) {
            audit(
                'quiz.live.stopped',
                "Stopped live quiz run {$closedRun->join_code} ({$reason})",
                $closedRun,
                [
                    'quiz_id' => $closedRun->quiz_id,
                    'reason' => $reason,
                ],
                $lecturer,
            );

            LiveQuizStopped::dispatch($closedRun, $reason);
        }

        return $closedRun;
    }

    /**
     * Automatically close a running live quiz if its countdown deadline has passed.
     */
    public function syncExpiration(LiveQuizRun $run): LiveQuizRun
    {
        $fresh = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)->find($run->id) ?? $run;

        if ($fresh->isExpired()) {
            return $this->stopRun($fresh, null, 'timer_expired');
        }

        return $fresh;
    }

    /**
     * Find a live quiz run by join code within an institution and sync timer expiration.
     */
    public function findByJoinCode(int $institutionId, string $joinCode): ?LiveQuizRun
    {
        $normalized = strtoupper(trim($joinCode));
        if ($normalized === '') {
            return null;
        }

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->with(['quiz', 'schoolClass', 'classSession'])
            ->where('institution_id', $institutionId)
            ->where('join_code', $normalized)
            ->first();

        return $run !== null ? $this->syncExpiration($run) : null;
    }

    /**
     * Return active (lobby or running) live quiz runs relevant to a student's enrollments (§7.8).
     *
     * @return EloquentCollection<int, LiveQuizRun>
     */
    public function getStudentActiveRuns(Student $student): EloquentCollection
    {
        $institutionId = (int) $student->institution_id;

        $enrolledClassIds = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->pluck('class_id')
            ->all();

        $runs = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->with(['quiz', 'schoolClass', 'classSession'])
            ->where('institution_id', $institutionId)
            ->whereIn('state', [LiveQuizRunState::Lobby->value, LiveQuizRunState::Running->value])
            ->where(function ($q) use ($enrolledClassIds): void {
                $q->whereNull('class_id');
                if ($enrolledClassIds !== []) {
                    $q->orWhereIn('class_id', $enrolledClassIds);
                }
            })
            ->latest('id')
            ->get();

        foreach ($runs as $idx => $run) {
            $synced = $this->syncExpiration($run);
            if ($synced->isClosed()) {
                $runs->forget($idx);
            } else {
                $runs->put($idx, $synced);
            }
        }

        return $runs->values();
    }

    /**
     * Evaluate full student eligibility to participate in a live quiz run (§7.8).
     *
     * @return array{
     *     eligible: bool,
     *     reason: string,
     *     message: string,
     *     requires_checkin: bool,
     *     is_checked_in: bool
     * }
     */
    public function evaluateStudentEligibility(LiveQuizRun $run, Student $student): array
    {
        $run = $this->syncExpiration($run);
        $requiresCheckin = $run->require_checkin && $run->class_session_id !== null;
        $isCheckedIn = ! $requiresCheckin || $this->isStudentCheckedInForRun($run, $student);

        if ((int) $student->institution_id !== (int) $run->institution_id) {
            return [
                'eligible' => false,
                'reason' => 'wrong_institution',
                'message' => __('This live quiz run belongs to a different institution.'),
                'requires_checkin' => $requiresCheckin,
                'is_checked_in' => false,
            ];
        }

        if ($student->isSuspended() || $student->hasLeft()) {
            return [
                'eligible' => false,
                'reason' => 'student_inactive',
                'message' => __('Your student profile is inactive or suspended and cannot join live quizzes.'),
                'requires_checkin' => $requiresCheckin,
                'is_checked_in' => $isCheckedIn,
            ];
        }

        if ($run->class_id !== null) {
            $enrolled = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $run->institution_id)
                ->where('class_id', $run->class_id)
                ->where('student_id', $student->id)
                ->where('status', EnrollmentStatus::Active->value)
                ->exists();

            if (! $enrolled) {
                return [
                    'eligible' => false,
                    'reason' => 'not_enrolled',
                    'message' => __('You must be actively enrolled in this class to participate in this live quiz.'),
                    'requires_checkin' => $requiresCheckin,
                    'is_checked_in' => $isCheckedIn,
                ];
            }
        }

        if ($requiresCheckin && ! $isCheckedIn) {
            return [
                'eligible' => false,
                'reason' => 'checkin_required',
                'message' => __('Attendance check-in required: please scan your QR pass for this class session before joining the live quiz.'),
                'requires_checkin' => true,
                'is_checked_in' => false,
            ];
        }

        if ($run->isClosed()) {
            return [
                'eligible' => false,
                'reason' => 'run_closed',
                'message' => __('This live quiz run has already ended.'),
                'requires_checkin' => $requiresCheckin,
                'is_checked_in' => $isCheckedIn,
            ];
        }

        return [
            'eligible' => true,
            'reason' => 'ok',
            'message' => __('Eligible to participate.'),
            'requires_checkin' => $requiresCheckin,
            'is_checked_in' => $isCheckedIn,
        ];
    }

    /**
     * Create or resume the student's QuizAttempt for an active running LiveQuizRun (§7.8).
     *
     * @throws AuthorizationException
     */
    public function startOrResumeStudentAttempt(LiveQuizRun $run, Student $student, User $user): QuizAttempt
    {
        if ((int) $user->institution_id !== (int) $run->institution_id) {
            throw new AuthorizationException(__('Cross-institution access denied.'));
        }

        if ($student->user_id !== null && (int) $student->user_id !== (int) $user->id) {
            throw new AuthorizationException(__('Student record does not belong to the authenticated user.'));
        }

        $run = $this->syncExpiration($run);
        $eval = $this->evaluateStudentEligibility($run, $student);

        if (! $eval['eligible']) {
            throw new InvalidArgumentException($eval['message']);
        }

        if (! $run->isRunning()) {
            throw new InvalidArgumentException(__('Please wait in the lobby until your lecturer starts the live quiz.'));
        }

        return DB::transaction(function () use ($run, $student, $user): QuizAttempt {
            $existing = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $run->institution_id)
                ->where('live_quiz_run_id', $run->id)
                ->where('student_id', $student->id)
                ->latest('id')
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            /** @var Quiz $quiz */
            $quiz = $run->quiz()->withoutGlobalScope(InstitutionScope::class)->firstOrFail();
            $quizQuestions = $quiz->quizQuestions()
                ->with(['question.options'])
                ->orderBy('order_position')
                ->get();

            if ($quizQuestions->isEmpty()) {
                throw new InvalidArgumentException(__('This live quiz currently has no questions configured.'));
            }

            $questionIds = $quizQuestions->pluck('question_id')->all();
            if ($quiz->shuffle_questions) {
                shuffle($questionIds);
            }

            $optionsOrder = [];
            foreach ($quizQuestions as $qq) {
                if ($qq->question === null || $qq->question->options->isEmpty()) {
                    continue;
                }

                if ($qq->question->type === QuestionType::Matching) {
                    $leftIds = $qq->question->options->pluck('id')->map(fn ($id): int => (int) $id)->all();
                    $rightIds = $leftIds;
                    if ($quiz->shuffle_options) {
                        shuffle($leftIds);
                        shuffle($rightIds);
                    }
                    $optionsOrder[(string) $qq->question->id] = [
                        'left' => $leftIds,
                        'right' => $rightIds,
                    ];
                } elseif ($quiz->shuffle_options) {
                    $optIds = $qq->question->options->pluck('id')->map(fn ($id): int => (int) $id)->all();
                    shuffle($optIds);
                    $optionsOrder[(string) $qq->question->id] = $optIds;
                }
            }

            $attemptNumber = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $run->institution_id)
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->count() + 1;

            return QuizAttempt::create([
                'institution_id' => $run->institution_id,
                'quiz_id' => $quiz->id,
                'live_quiz_run_id' => $run->id,
                'user_id' => $user->id,
                'student_id' => $student->id,
                'attempt_number' => $attemptNumber,
                'status' => QuizAttemptStatus::InProgress,
                'started_at' => now(),
                'total_marks' => $quiz->total_marks,
                'question_order' => $questionIds,
                'options_order' => $optionsOrder,
            ]);
        });
    }

    /**
     * Submit and immediately auto-mark a student's live quiz attempt via QuizGrader (§7.8).
     */
    public function submitStudentAttempt(LiveQuizRun $run, QuizAttempt $attempt, bool $isTimedOut = false): QuizAttempt
    {
        if ((int) $attempt->live_quiz_run_id !== (int) $run->id) {
            throw new InvalidArgumentException(__('Attempt does not belong to this live quiz run.'));
        }

        if ($attempt->isFinished()) {
            return $attempt->fresh(['answers.question.options', 'quiz', 'liveRun']) ?? $attempt;
        }

        $graded = $this->quizGrader->gradeAttempt($attempt, isTimedOut: $isTimedOut);
        $fresh = $graded->fresh(['answers.question.options', 'quiz', 'liveRun']) ?? $graded;

        LiveQuizSubmissionRecorded::dispatch($run, $fresh);

        return $fresh;
    }

    /**
     * Compute instant auto-marked leaderboard and per-question accuracy for a live quiz run (§7.8).
     *
     * @return array{
     *     summary: array{
     *         joined_count: int,
     *         in_progress_count: int,
     *         submitted_count: int,
     *         passed_count: int,
     *         pass_rate: float,
     *         average_score: float,
     *         average_percentage: float,
     *         highest_score: float,
     *         lowest_score: float,
     *         total_marks: float
     *     },
     *     student_results: Collection<int, array{
     *         rank: int|null,
     *         attempt_id: int,
     *         student_id: int|null,
     *         student_code: string,
     *         student_name: string,
     *         status: string,
     *         status_label: string,
     *         score: float,
     *         total_marks: float,
     *         percentage: float,
     *         passed: bool,
     *         answered_count: int,
     *         correct_count: int,
     *         time_spent_seconds: int,
     *         completed_at: string|null
     *     }>,
     *     question_breakdown: Collection<int, array{
     *         order_position: int,
     *         question_id: int,
     *         title: string,
     *         question_text: string,
     *         type_label: string,
     *         max_marks: float,
     *         live_answers_count: int,
     *         graded_responses_count: int,
     *         correct_count: int,
     *         incorrect_count: int,
     *         accuracy_percentage: float,
     *         options_distribution: array<int, array{
     *             option_id: int,
     *             option_text: string,
     *             is_correct: bool,
     *             chosen_count: int,
     *             percentage: float
     *         }>
     *     }>
     * }
     */
    public function getRunResultsSummary(LiveQuizRun $run, ?string $search = null): array
    {
        $institutionId = (int) $run->institution_id;

        /** @var Quiz|null $quiz */
        $quiz = $run->quiz()
            ->withoutGlobalScope(InstitutionScope::class)
            ->with(['quizQuestions.question.options'])
            ->first();

        $totalMarks = (float) ($quiz->total_marks ?? 0.0);

        $attempts = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'student' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'user' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'answers',
            ])
            ->where('institution_id', $institutionId)
            ->where('live_quiz_run_id', $run->id)
            ->get();

        $finished = $attempts->filter(fn (QuizAttempt $a): bool => $a->status->isFinished());
        $inProgressCount = $attempts->filter(fn (QuizAttempt $a): bool => $a->status === QuizAttemptStatus::InProgress)->count();
        $submittedCount = $finished->count();
        $passedCount = $finished->filter(fn (QuizAttempt $a): bool => (bool) ($a->passed ?? false))->count();

        $scores = $finished->map(fn (QuizAttempt $a): float => (float) ($a->score ?? 0.0));
        $avgScore = $submittedCount > 0 ? round((float) $scores->avg(), 2) : 0.0;
        $avgPct = $submittedCount > 0
            ? round((float) $finished->avg(fn (QuizAttempt $a): float => (float) ($a->percentage ?? 0.0)), 1)
            : 0.0;

        $sortedFinished = $finished
            ->sort(function (QuizAttempt $a, QuizAttempt $b): int {
                $scoreCmp = ((float) ($b->score ?? 0.0)) <=> ((float) ($a->score ?? 0.0));
                if ($scoreCmp !== 0) {
                    return $scoreCmp;
                }

                return $a->time_spent_seconds <=> $b->time_spent_seconds;
            })
            ->values();

        /** @var array<int, int> $rankByAttemptId */
        $rankByAttemptId = [];
        foreach ($sortedFinished as $idx => $finAttempt) {
            $rankByAttemptId[$finAttempt->id] = $idx + 1;
        }

        $cleanSearch = $search !== null && trim($search) !== '' ? strtolower(trim($search)) : null;

        $studentRows = $attempts
            ->map(function (QuizAttempt $attempt) use ($rankByAttemptId, $totalMarks): array {
                $student = $attempt->student;
                $user = $attempt->user;
                $name = $student !== null
                    ? $student->full_name
                    : ($user !== null ? $user->name : (string) __('Student'));
                $code = $student !== null ? $student->student_code : '—';
                $isFinished = $attempt->status->isFinished();

                return [
                    'rank' => $rankByAttemptId[$attempt->id] ?? null,
                    'attempt_id' => $attempt->id,
                    'student_id' => $attempt->student_id,
                    'student_code' => $code,
                    'student_name' => $name,
                    'status' => $attempt->status->value,
                    'status_label' => $attempt->status === QuizAttemptStatus::InProgress
                        ? (string) __('In Progress')
                        : ($attempt->status === QuizAttemptStatus::TimedOut ? (string) __('Time Ended') : (string) __('Auto-Marked')),
                    'score' => (float) ($attempt->score ?? 0.0),
                    'total_marks' => (float) ($attempt->total_marks ?? $totalMarks),
                    'percentage' => (float) ($attempt->percentage ?? 0.0),
                    'passed' => $isFinished && (bool) ($attempt->passed ?? false),
                    'answered_count' => $attempt->answers->count(),
                    'correct_count' => $attempt->answers->where('is_correct', true)->count(),
                    'time_spent_seconds' => (int) $attempt->time_spent_seconds,
                    'completed_at' => $attempt->completed_at?->toIso8601String(),
                ];
            });

        if ($cleanSearch !== null) {
            $studentRows = $studentRows->filter(function (array $row) use ($cleanSearch): bool {
                return str_contains(strtolower($row['student_name']), $cleanSearch)
                    || str_contains(strtolower($row['student_code']), $cleanSearch);
            });
        }

        $studentRows = $studentRows
            ->sort(function (array $a, array $b): int {
                if ($a['rank'] !== null && $b['rank'] !== null) {
                    return $a['rank'] <=> $b['rank'];
                }
                if ($a['rank'] !== null) {
                    return -1;
                }
                if ($b['rank'] !== null) {
                    return 1;
                }

                return strcmp($a['student_name'], $b['student_name']);
            })
            ->values();

        $finishedIds = $finished->pluck('id')->all();
        $allAnswersByQuestion = $attempts
            ->flatMap(fn (QuizAttempt $a) => $a->answers)
            ->groupBy('question_id');

        $questionRows = collect();
        if ($quiz !== null) {
            foreach ($quiz->quizQuestions->sortBy('order_position') as $qq) {
                $question = $qq->question;
                if ($question === null) {
                    continue;
                }

                /** @var Collection<int, QuizAttemptAnswer> $qAnswers */
                $qAnswers = $allAnswersByQuestion->get($question->id, collect());
                $gradedAnswers = $qAnswers->filter(
                    fn (QuizAttemptAnswer $ans): bool => in_array($ans->quiz_attempt_id, $finishedIds, true),
                );

                $gradedCount = $gradedAnswers->count();
                $correctCount = $gradedAnswers->where('is_correct', true)->count();
                $incorrectCount = max(0, $gradedCount - $correctCount);
                $accuracy = $gradedCount > 0 ? round(($correctCount / $gradedCount) * 100, 1) : 0.0;

                $liveAnswersCount = $qAnswers->count();
                $optionsDist = [];
                foreach ($question->options->sortBy('order_position') as $opt) {
                    $chosen = 0;
                    foreach ($qAnswers as $ans) {
                        if ($ans->selected_option_id === $opt->id) {
                            $chosen++;
                        } elseif (is_array($ans->selected_option_ids) && in_array($opt->id, $ans->selected_option_ids, true)) {
                            $chosen++;
                        }
                    }

                    $optionsDist[] = [
                        'option_id' => $opt->id,
                        'option_text' => $opt->option_text ?? 'Option #'.$opt->id,
                        'is_correct' => (bool) $opt->is_correct,
                        'chosen_count' => $chosen,
                        'percentage' => $liveAnswersCount > 0 ? round(($chosen / $liveAnswersCount) * 100, 1) : 0.0,
                    ];
                }

                $questionRows->push([
                    'order_position' => (int) $qq->order_position,
                    'question_id' => $question->id,
                    'title' => (string) $question->title,
                    'question_text' => (string) $question->question_text,
                    'type_label' => $question->type->label(),
                    'max_marks' => $qq->getEffectiveMarks(),
                    'live_answers_count' => $liveAnswersCount,
                    'graded_responses_count' => $gradedCount,
                    'correct_count' => $correctCount,
                    'incorrect_count' => $incorrectCount,
                    'accuracy_percentage' => $accuracy,
                    'options_distribution' => $optionsDist,
                ]);
            }
        }

        return [
            'summary' => [
                'joined_count' => $attempts->count(),
                'in_progress_count' => $inProgressCount,
                'submitted_count' => $submittedCount,
                'passed_count' => $passedCount,
                'pass_rate' => $submittedCount > 0 ? round(($passedCount / $submittedCount) * 100, 1) : 0.0,
                'average_score' => $avgScore,
                'average_percentage' => $avgPct,
                'highest_score' => $submittedCount > 0 ? round((float) ($scores->max() ?? 0.0), 2) : 0.0,
                'lowest_score' => $submittedCount > 0 ? round((float) ($scores->min() ?? 0.0), 2) : 0.0,
                'total_marks' => $totalMarks,
            ],
            'student_results' => $studentRows,
            'question_breakdown' => $questionRows,
        ];
    }

    /**
     * Export instant auto-marked live quiz run results as UTF-8 BOM CSV (§7.8, §13).
     */
    public function exportRunResultsCsv(LiveQuizRun $run): StreamedResponse
    {
        $results = $this->getRunResultsSummary($run);
        $filename = 'live-quiz-'.$run->join_code.'-results.csv';

        return response()->streamDownload(function () use ($results): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Rank',
                'Student Code',
                'Student Name',
                'Status',
                'Score',
                'Total Marks',
                'Percentage',
                'Result',
                'Correct Answers',
                'Time Spent (s)',
                'Submitted At',
            ]);

            foreach ($results['student_results'] as $row) {
                fputcsv($handle, [
                    $row['rank'] !== null ? (string) $row['rank'] : '—',
                    $row['student_code'],
                    $row['student_name'],
                    $row['status_label'],
                    number_format($row['score'], 2),
                    number_format($row['total_marks'], 2),
                    number_format($row['percentage'], 1).'%',
                    $row['status'] === QuizAttemptStatus::InProgress->value
                        ? 'In Progress'
                        : ($row['passed'] ? 'Passed' : 'Needs Review'),
                    (string) $row['correct_count'],
                    (string) $row['time_spent_seconds'],
                    $row['completed_at'] ?? '—',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Determine whether a student meets session check-in rules for a live quiz run (§7.8).
     */
    public function isStudentCheckedInForRun(LiveQuizRun $run, Student $student): bool
    {
        if (! $run->require_checkin || $run->class_session_id === null) {
            return true;
        }

        return AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('session_id', $run->class_session_id)
            ->where('student_id', $student->id)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value])
            ->exists();
    }

    /**
     * Compute live classroom roster & attempt metrics for the lecturer console.
     *
     * @return array{
     *     eligible_students: int,
     *     checked_in_students: int,
     *     joined_attempts: int,
     *     in_progress_attempts: int,
     *     completed_attempts: int,
     *     average_percentage: float|null
     * }
     */
    public function getRunMetrics(LiveQuizRun $run): array
    {
        $institutionId = (int) $run->institution_id;

        $eligibleStudents = 0;
        if ($run->class_id !== null) {
            $eligibleStudents = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('class_id', $run->class_id)
                ->where('status', EnrollmentStatus::Active->value)
                ->distinct('student_id')
                ->count('student_id');
        }

        $checkedInStudents = 0;
        if ($run->class_session_id !== null) {
            $checkedInStudents = AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('session_id', $run->class_session_id)
                ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value])
                ->distinct('student_id')
                ->count('student_id');
        }

        $attempts = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('live_quiz_run_id', $run->id)
            ->get(['id', 'status', 'percentage']);

        $inProgress = $attempts->filter(fn (QuizAttempt $a): bool => $a->status === QuizAttemptStatus::InProgress)->count();
        $completed = $attempts->filter(fn (QuizAttempt $a): bool => $a->status->isFinished())->count();
        $scored = $attempts->filter(fn (QuizAttempt $a): bool => $a->status->isFinished() && $a->percentage !== null);

        $avg = $scored->isNotEmpty()
            ? round((float) $scored->avg('percentage'), 1)
            : null;

        return [
            'eligible_students' => $eligibleStudents,
            'checked_in_students' => $checkedInStudents,
            'joined_attempts' => $attempts->count(),
            'in_progress_attempts' => $inProgress,
            'completed_attempts' => $completed,
            'average_percentage' => $avg,
        ];
    }

    private function closeLockedRun(LiveQuizRun $locked, ?User $lecturer, string $reason): LiveQuizRun
    {
        $inProgressAttempts = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $locked->institution_id)
            ->where('live_quiz_run_id', $locked->id)
            ->where('status', QuizAttemptStatus::InProgress->value)
            ->get();

        $timedOut = $reason === 'timer_expired';
        foreach ($inProgressAttempts as $attempt) {
            $this->quizGrader->gradeAttempt($attempt, isTimedOut: $timedOut);
        }

        $locked->update([
            'state' => LiveQuizRunState::Closed,
            'ended_at' => now(),
            'ended_by' => $lecturer?->id,
        ]);

        return $locked->fresh() ?? $locked;
    }

    private function validateDuration(int $seconds): int
    {
        if ($seconds < 10 || $seconds > 14400) {
            throw new InvalidArgumentException(__('Live quiz duration must be between 10 seconds and 4 hours.'));
        }

        return $seconds;
    }

    private function generateUniqueJoinCode(int $institutionId): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            $exists = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('join_code', $code)
                ->exists();

            if (! $exists) {
                return $code;
            }
        }

        return strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * @throws AuthorizationException
     */
    private function guardLecturerForQuiz(Quiz $quiz, User $lecturer): void
    {
        if (! $lecturer->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ])) {
            throw new AuthorizationException(__('Only lecturers or administrators can manage live quiz runs.'));
        }

        if (! $lecturer->hasRole(RoleName::SuperAdmin->value)
            && (int) $lecturer->institution_id !== (int) $quiz->institution_id) {
            throw new AuthorizationException(__('Cross-institution access denied.'));
        }

        if ($lecturer->hasRole(RoleName::Teacher->value)
            && ! $lecturer->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            $ownsQuiz = (int) $quiz->created_by === (int) $lecturer->id;
            $ownsClass = $quiz->class_id !== null && SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('id', $quiz->class_id)
                ->where('teacher_id', $lecturer->id)
                ->exists();

            if (! $ownsQuiz && ! $ownsClass) {
                throw new AuthorizationException(__('You do not teach or own this quiz.'));
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function guardLecturerForRun(LiveQuizRun $run, User $lecturer): void
    {
        /** @var Quiz|null $quiz */
        $quiz = $run->quiz()->withoutGlobalScope(InstitutionScope::class)->first();
        if ($quiz !== null) {
            $this->guardLecturerForQuiz($quiz, $lecturer);

            return;
        }

        if (! $lecturer->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ])) {
            throw new AuthorizationException(__('Only lecturers or administrators can manage live quiz runs.'));
        }

        if (! $lecturer->hasRole(RoleName::SuperAdmin->value)
            && (int) $lecturer->institution_id !== (int) $run->institution_id) {
            throw new AuthorizationException(__('Cross-institution access denied.'));
        }
    }
}
