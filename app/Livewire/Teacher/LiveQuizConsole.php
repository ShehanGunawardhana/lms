<?php

declare(strict_types=1);

namespace App\Livewire\Teacher;

use App\Enums\LiveQuizRunState;
use App\Enums\RoleName;
use App\Models\ClassSession;
use App\Models\LiveQuizRun;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\LiveQuizRunService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[Layout('layouts.app')]
class LiveQuizConsole extends Component
{
    public int $quizId;

    public ?int $activeRunId = null;

    public ?int $selectedSessionId = null;

    public int $durationMinutes = 10;

    public bool $requireCheckin = true;

    public string $resultsTab = 'leaderboard';

    public string $resultsSearch = '';

    public string $errorMessage = '';

    public function mount(int $quiz, ?int $run = null, ?LiveQuizRunService $runService = null): void
    {
        $user = $this->requireAuthorizedUser();
        $quizModel = $this->loadAuthorizedQuiz($quiz, $user);

        $this->quizId = $quizModel->id;
        $this->durationMinutes = max(1, (int) ($quizModel->time_limit_minutes ?? 10));
        $this->selectedSessionId = $quizModel->class_session_id;
        $this->requireCheckin = (bool) portal_setting('quiz.live.require_checkin', true);

        $service = $runService ?? app(LiveQuizRunService::class);

        if ($run !== null) {
            $requestedRun = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $quizModel->institution_id)
                ->where('quiz_id', $quizModel->id)
                ->findOrFail($run);

            $requestedRun = $service->syncExpiration($requestedRun);
            $this->activeRunId = $requestedRun->id;

            return;
        }

        $activeRun = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $quizModel->institution_id)
            ->where('quiz_id', $quizModel->id)
            ->whereIn('state', [LiveQuizRunState::Lobby->value, LiveQuizRunState::Running->value])
            ->latest('id')
            ->first();

        if ($activeRun !== null) {
            $activeRun = $service->syncExpiration($activeRun);
            $this->activeRunId = $activeRun->id;
        }
    }

    public function openLobby(LiveQuizRunService $service): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $quiz = $this->loadAuthorizedQuiz($this->quizId, $user);
            $session = $this->resolveSelectedSession($quiz);

            $run = $service->openLobby(
                quiz: $quiz,
                lecturer: $user,
                session: $session,
                durationSeconds: max(1, $this->durationMinutes) * 60,
                requireCheckin: $this->requireCheckin,
            );

            $this->activeRunId = $run->id;
            $this->dispatchTimerSync($run);
            session()->flash('status', __('Lobby :code opened. Students can join when ready.', ['code' => $run->join_code]));
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function startImmediately(LiveQuizRunService $service): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $quiz = $this->loadAuthorizedQuiz($this->quizId, $user);
            $session = $this->resolveSelectedSession($quiz);

            $run = $service->launchImmediate(
                quiz: $quiz,
                lecturer: $user,
                session: $session,
                durationSeconds: max(1, $this->durationMinutes) * 60,
                requireCheckin: $this->requireCheckin,
            );

            $this->activeRunId = $run->id;
            $this->dispatchTimerSync($run);
            session()->flash('status', __('Live quiz run :code is now running.', ['code' => $run->join_code]));
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function startRun(LiveQuizRunService $service): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $run = $this->loadActiveRun($user);
            if ($run === null) {
                return;
            }

            $started = $service->startRun($run, $user, max(1, $this->durationMinutes) * 60);
            $this->activeRunId = $started->id;
            $this->dispatchTimerSync($started);
            session()->flash('status', __('Live timer started!'));
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function stopRun(LiveQuizRunService $service): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $run = $this->loadActiveRun($user);
            if ($run === null) {
                return;
            }

            $stopped = $service->stopRun($run, $user, 'stopped_by_lecturer');
            $this->activeRunId = $stopped->id;
            $this->dispatchTimerSync($stopped);
            session()->flash('status', __('Live quiz run closed. All in-progress responses finalized.'));
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function extendTimer(LiveQuizRunService $service, int $seconds): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $run = $this->loadActiveRun($user);
            if ($run === null) {
                return;
            }

            $updated = $service->extendTimer($run, $user, $seconds);
            $this->activeRunId = $updated->id;
            $this->dispatchTimerSync($updated);
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function setQuestion(LiveQuizRunService $service, int $questionNumber): void
    {
        $this->errorMessage = '';

        try {
            $user = $this->requireAuthorizedUser();
            $run = $this->loadActiveRun($user);
            if ($run === null) {
                return;
            }

            $updated = $service->setCurrentQuestion($run, $user, $questionNumber);
            $this->activeRunId = $updated->id;
            $this->dispatchTimerSync($updated);
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function previousQuestion(LiveQuizRunService $service): void
    {
        $user = $this->requireAuthorizedUser();
        $run = $this->loadActiveRun($user);
        if ($run === null) {
            return;
        }

        $this->setQuestion($service, max(1, (int) $run->current_question - 1));
    }

    public function nextQuestion(LiveQuizRunService $service): void
    {
        $user = $this->requireAuthorizedUser();
        $run = $this->loadActiveRun($user);
        if ($run === null) {
            return;
        }

        $this->setQuestion($service, (int) $run->current_question + 1);
    }

    public function refreshRunState(LiveQuizRunService $service): void
    {
        if ($this->activeRunId === null) {
            return;
        }

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)->find($this->activeRunId);
        if ($run !== null) {
            $synced = $service->syncExpiration($run);
            $this->dispatchTimerSync($synced);
        }
    }

    public function checkTimerExpiration(LiveQuizRunService $service): void
    {
        $this->refreshRunState($service);
    }

    public function inspectRun(int $runId, LiveQuizRunService $service): void
    {
        $this->errorMessage = '';
        $user = $this->requireAuthorizedUser();
        $quiz = $this->loadAuthorizedQuiz($this->quizId, $user);

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $quiz->institution_id)
            ->where('quiz_id', $quiz->id)
            ->find($runId);

        if ($run !== null) {
            $synced = $service->syncExpiration($run);
            $this->activeRunId = $synced->id;
            $this->dispatchTimerSync($synced);
        }
    }

    public function startNewRunSetup(): void
    {
        $this->errorMessage = '';
        if ($this->activeRunId !== null) {
            $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)->find($this->activeRunId);
            if ($run !== null && $run->isActive()) {
                return;
            }
        }

        $this->activeRunId = null;
    }

    public function setResultsTab(string $tab): void
    {
        if (in_array($tab, ['leaderboard', 'questions'], true)) {
            $this->resultsTab = $tab;
        }
    }

    public function exportResultsCsv(LiveQuizRunService $service): ?StreamedResponse
    {
        $user = $this->requireAuthorizedUser();
        $run = $this->loadActiveRun($user);
        if ($run === null) {
            return null;
        }

        return $service->exportRunResultsCsv($run);
    }

    public function render(LiveQuizRunService $service): View
    {
        $user = $this->requireAuthorizedUser();
        $quiz = $this->loadAuthorizedQuiz($this->quizId, $user);
        $quiz->load(['schoolClass', 'classSession', 'quizQuestions.question.options']);

        $activeRun = null;
        if ($this->activeRunId !== null) {
            $found = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->with(['classSession', 'startedBy', 'endedBy'])
                ->where('institution_id', $quiz->institution_id)
                ->where('quiz_id', $quiz->id)
                ->find($this->activeRunId);

            if ($found !== null) {
                $activeRun = $service->syncExpiration($found);
            }
        }

        $sessionsQuery = ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $quiz->institution_id)
            ->orderByDesc('date')
            ->orderByDesc('starts_at');

        if ($quiz->class_id !== null) {
            $sessionsQuery->where('class_id', $quiz->class_id);
        }

        $sessions = $sessionsQuery->limit(25)->get();

        $metrics = $activeRun !== null ? $service->getRunMetrics($activeRun) : null;
        $runResults = $activeRun !== null ? $service->getRunResultsSummary($activeRun, $this->resultsSearch) : null;

        $recentRuns = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->with(['classSession', 'startedBy'])
            ->where('institution_id', $quiz->institution_id)
            ->where('quiz_id', $quiz->id)
            ->latest('id')
            ->limit(10)
            ->get();

        $quizQuestions = $quiz->quizQuestions->values();
        $totalQuestions = $quizQuestions->count();
        $currentIndex = $activeRun !== null
            ? max(0, min(max(0, $totalQuestions - 1), (int) $activeRun->current_question - 1))
            : 0;
        $currentQuizQuestion = $quizQuestions->get($currentIndex);

        return view('livewire.teacher.live-quiz-console', [
            'quiz' => $quiz,
            'activeRun' => $activeRun,
            'metrics' => $metrics,
            'runResults' => $runResults,
            'sessions' => $sessions,
            'recentRuns' => $recentRuns,
            'quizQuestions' => $quizQuestions,
            'totalQuestions' => $totalQuestions,
            'currentQuizQuestion' => $currentQuizQuestion,
            'remainingSeconds' => $activeRun !== null ? $activeRun->remainingSeconds() : 0,
            'endsAtIso' => $activeRun?->ends_at?->toIso8601String(),
            'serverNowIso' => now()->toIso8601String(),
        ]);
    }

    private function requireAuthorizedUser(): User
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ])) {
            abort(403, __('Live quiz controls are restricted to lecturers and administrators.'));
        }

        return $user;
    }

    private function loadAuthorizedQuiz(int $quizId, User $user): Quiz
    {
        /** @var Quiz $quiz */
        $quiz = Quiz::withoutGlobalScope(InstitutionScope::class)->findOrFail($quizId);

        if (! $user->hasRole(RoleName::SuperAdmin->value)
            && (int) $user->institution_id !== (int) $quiz->institution_id) {
            abort(403, __('Cross-institution access denied.'));
        }

        if ($user->hasRole(RoleName::Teacher->value)
            && ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            $ownsQuiz = (int) $quiz->created_by === (int) $user->id;
            $ownsClass = $quiz->class_id !== null && SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('id', $quiz->class_id)
                ->where('teacher_id', $user->id)
                ->exists();

            if (! $ownsQuiz && ! $ownsClass) {
                abort(403, __('You do not own or teach this quiz.'));
            }
        }

        return $quiz;
    }

    private function resolveSelectedSession(Quiz $quiz): ?ClassSession
    {
        if ($this->selectedSessionId === null) {
            return null;
        }

        return ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $quiz->institution_id)
            ->find($this->selectedSessionId);
    }

    private function loadActiveRun(User $user): ?LiveQuizRun
    {
        if ($this->activeRunId === null) {
            return null;
        }

        $quiz = $this->loadAuthorizedQuiz($this->quizId, $user);

        return LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $quiz->institution_id)
            ->where('quiz_id', $quiz->id)
            ->find($this->activeRunId);
    }

    private function dispatchTimerSync(LiveQuizRun $run): void
    {
        $this->dispatch(
            'live-quiz-sync-timer',
            runId: $run->id,
            state: $run->state->value,
            remainingSeconds: $run->remainingSeconds(),
            endsAtIso: $run->ends_at?->toIso8601String(),
            serverNowIso: now()->toIso8601String(),
        );
    }
}
