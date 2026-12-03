<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LiveQuizRunState;
use App\Enums\QuizAttemptStatus;
use App\Enums\RoleName;
use App\Events\LiveQuizLobbyOpened;
use App\Events\LiveQuizQuestionChanged;
use App\Events\LiveQuizStarted;
use App\Events\LiveQuizStopped;
use App\Events\LiveQuizTimerUpdated;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\LiveQuizRun;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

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
