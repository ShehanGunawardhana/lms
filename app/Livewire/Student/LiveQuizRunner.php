<?php

declare(strict_types=1);

namespace App\Livewire\Student;

use App\Enums\QuizAttemptStatus;
use App\Enums\RoleName;
use App\Models\LiveQuizRun;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\Student;
use App\Models\User;
use App\Services\LiveQuizRunService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
class LiveQuizRunner extends Component
{
    public ?int $runId = null;

    public string $joinCodeInput = '';

    public ?int $attemptId = null;

    public int $activeQuestionIndex = 0;

    public ?int $selectedOptionId = null;

    /**
     * @var array<int, int>
     */
    public array $selectedOptionIds = [];

    public string $textAnswer = '';

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function mount(?int $run = null, ?LiveQuizRunService $runService = null): void
    {
        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);
        $service = $runService ?? app(LiveQuizRunService::class);

        if ($run !== null) {
            /** @var LiveQuizRun $found */
            $found = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $user->institution_id)
                ->findOrFail($run);

            $synced = $service->syncExpiration($found);
            $this->runId = $synced->id;
            $this->syncRunState($service);

            return;
        }

        $codeParam = request()->query('code');
        if (is_string($codeParam) && trim($codeParam) !== '' && $student !== null) {
            $found = $service->findByJoinCode((int) $student->institution_id, $codeParam);
            if ($found !== null) {
                $this->runId = $found->id;
                $this->syncRunState($service);
            } else {
                $this->errorMessage = __('No live quiz found matching join code :code.', ['code' => strtoupper(trim($codeParam))]);
            }
        }
    }

    public function joinByCode(LiveQuizRunService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);
        if ($student === null) {
            $this->errorMessage = __('No student profile is linked to your account.');

            return;
        }

        $code = strtoupper(trim($this->joinCodeInput));
        if ($code === '') {
            $this->errorMessage = __('Please enter the classroom join code.');

            return;
        }

        $run = $service->findByJoinCode((int) $student->institution_id, $code);
        if ($run === null) {
            $this->errorMessage = __('No live quiz found matching join code :code.', ['code' => $code]);

            return;
        }

        $this->runId = $run->id;
        $this->attemptId = null;
        $this->activeQuestionIndex = 0;
        $this->syncRunState($service);
    }

    public function selectRun(int $runId, LiveQuizRunService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireStudentUser();
        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $user->institution_id)
            ->find($runId);

        if ($run === null) {
            $this->errorMessage = __('Live quiz run not found.');

            return;
        }

        $this->runId = $run->id;
        $this->attemptId = null;
        $this->activeQuestionIndex = 0;
        $this->syncRunState($service);
    }

    public function backToDirectory(): void
    {
        $this->runId = null;
        $this->attemptId = null;
        $this->activeQuestionIndex = 0;
        $this->errorMessage = '';
        $this->statusMessage = '';
    }

    public function syncRunState(LiveQuizRunService $service): void
    {
        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);

        if ($this->runId === null || $student === null) {
            return;
        }

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->find($this->runId);

        if ($run === null) {
            return;
        }

        $run = $service->syncExpiration($run);

        $attempt = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('live_quiz_run_id', $run->id)
            ->where('student_id', $student->id)
            ->latest('id')
            ->first();

        if ($run->isClosed()) {
            if ($attempt !== null && $attempt->isInProgress()) {
                $attempt = $service->submitStudentAttempt($run, $attempt, true);
            }
            $this->attemptId = $attempt?->id;
            $this->dispatchTimerSync($run);

            return;
        }

        $eval = $service->evaluateStudentEligibility($run, $student);
        if (! $eval['eligible']) {
            $this->errorMessage = $eval['message'];
            $this->attemptId = $attempt?->id;
            $this->dispatchTimerSync($run);

            return;
        }

        $this->errorMessage = '';

        if ($run->isRunning() && $attempt === null) {
            try {
                $attempt = $service->startOrResumeStudentAttempt($run, $student, $user);
                $this->attemptId = $attempt->id;
                $this->loadQuestionAt(0, $attempt);
            } catch (Throwable $e) {
                $this->errorMessage = $e->getMessage();
            }
        } elseif ($attempt !== null) {
            $wasUnloaded = $this->attemptId !== $attempt->id;
            $this->attemptId = $attempt->id;
            if ($wasUnloaded) {
                $this->loadQuestionAt(0, $attempt);
            }
        }

        $this->dispatchTimerSync($run);
    }

    public function checkTimerExpiration(LiveQuizRunService $service): void
    {
        $this->syncRunState($service);
    }

    public function goToQuestion(int $index, LiveQuizRunService $service): void
    {
        $attempt = $this->resolveActiveInProgressAttempt($service);
        if ($attempt === null) {
            return;
        }

        $this->loadQuestionAt($index, $attempt);
    }

    public function previousQuestion(LiveQuizRunService $service): void
    {
        if ($this->activeQuestionIndex > 0) {
            $this->goToQuestion($this->activeQuestionIndex - 1, $service);
        }
    }

    public function nextQuestion(LiveQuizRunService $service): void
    {
        $attempt = $this->resolveActiveInProgressAttempt($service);
        if ($attempt === null) {
            return;
        }

        $count = $attempt->getQuestionsSequence()->count();
        if ($this->activeQuestionIndex < $count - 1) {
            $this->loadQuestionAt($this->activeQuestionIndex + 1, $attempt);
        }
    }

    public function selectSingleOption(int $optionId, LiveQuizRunService $service): void
    {
        $attempt = $this->resolveActiveInProgressAttempt($service);
        if ($attempt === null) {
            return;
        }

        $question = $this->getActiveQuestion($attempt);
        if ($question === null) {
            return;
        }

        if (! $question->options()->where('id', $optionId)->exists()) {
            return;
        }

        $this->selectedOptionId = $optionId;

        $answer = QuizAttemptAnswer::firstOrNew([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $question->id,
        ]);
        $answer->selected_option_id = $optionId;
        $answer->save();
    }

    public function toggleMultipleOption(int $optionId, LiveQuizRunService $service): void
    {
        $attempt = $this->resolveActiveInProgressAttempt($service);
        if ($attempt === null) {
            return;
        }

        $question = $this->getActiveQuestion($attempt);
        if ($question === null) {
            return;
        }

        if (! $question->options()->where('id', $optionId)->exists()) {
            return;
        }

        if (in_array($optionId, $this->selectedOptionIds, true)) {
            $this->selectedOptionIds = array_values(array_filter(
                $this->selectedOptionIds,
                fn (int $id): bool => $id !== $optionId,
            ));
        } else {
            $this->selectedOptionIds[] = $optionId;
        }

        $answer = QuizAttemptAnswer::firstOrNew([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $question->id,
        ]);
        $answer->selected_option_ids = $this->selectedOptionIds;
        $answer->save();
    }

    public function saveTextAnswer(LiveQuizRunService $service): void
    {
        $attempt = $this->resolveActiveInProgressAttempt($service);
        if ($attempt === null) {
            return;
        }

        $question = $this->getActiveQuestion($attempt);
        if ($question === null) {
            return;
        }

        $answer = QuizAttemptAnswer::firstOrNew([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $question->id,
        ]);
        $answer->text_answer = $this->textAnswer;
        $answer->save();
    }

    public function submitAttempt(LiveQuizRunService $service): void
    {
        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);

        if ($this->runId === null || $this->attemptId === null || $student === null) {
            return;
        }

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->find($this->runId);

        if ($run === null) {
            return;
        }

        $run = $service->syncExpiration($run);

        $attempt = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('live_quiz_run_id', $run->id)
            ->where('student_id', $student->id)
            ->find($this->attemptId);

        if ($attempt === null || $attempt->isFinished()) {
            return;
        }

        $graded = $service->submitStudentAttempt($run, $attempt, isTimedOut: $run->isClosed());
        $this->attemptId = $graded->id;
        $this->statusMessage = __('Your answers have been submitted and auto-marked!');
    }

    public function render(LiveQuizRunService $service): View
    {
        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);

        $activeRuns = $student !== null
            ? $service->getStudentActiveRuns($student)
            : new Collection;

        $eligibilityMap = [];
        if ($student !== null) {
            foreach ($activeRuns as $listedRun) {
                $eligibilityMap[$listedRun->id] = $service->evaluateStudentEligibility($listedRun, $student);
            }
        }

        $currentRun = null;
        $eligibility = null;
        $attempt = null;
        /** @var Collection<int, Question> $questions */
        $questions = new Collection;
        $currentQuestion = null;
        /** @var Collection<int, QuestionOption> $currentOptions */
        $currentOptions = new Collection;
        /** @var array<int, QuizAttemptAnswer> $answersByQuestion */
        $answersByQuestion = [];

        if ($this->runId !== null && $student !== null) {
            $foundRun = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
                ->with(['quiz', 'schoolClass', 'classSession'])
                ->where('institution_id', $student->institution_id)
                ->find($this->runId);

            if ($foundRun !== null) {
                $currentRun = $service->syncExpiration($foundRun);
                $eligibility = $service->evaluateStudentEligibility($currentRun, $student);

                $attempt = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
                    ->with(['answers.question.options', 'quiz'])
                    ->where('institution_id', $currentRun->institution_id)
                    ->where('live_quiz_run_id', $currentRun->id)
                    ->where('student_id', $student->id)
                    ->latest('id')
                    ->first();

                if ($attempt !== null) {
                    $questions = $attempt->getQuestionsSequence();
                    $currentQuestion = $questions->get($this->activeQuestionIndex);
                    if ($currentQuestion !== null) {
                        $currentOptions = $this->getOrderedOptionsFor($attempt, $currentQuestion);
                    }

                    foreach ($attempt->answers as $ans) {
                        $answersByQuestion[$ans->question_id] = $ans;
                    }
                }
            }
        }

        return view('livewire.student.live-quiz-runner', [
            'student' => $student,
            'activeRuns' => $activeRuns,
            'eligibilityMap' => $eligibilityMap,
            'currentRun' => $currentRun,
            'eligibility' => $eligibility,
            'attempt' => $attempt,
            'questions' => $questions,
            'currentQuestion' => $currentQuestion,
            'currentOptions' => $currentOptions,
            'answersByQuestion' => $answersByQuestion,
            'remainingSeconds' => $currentRun !== null ? $currentRun->remainingSeconds() : 0,
            'endsAtIso' => $currentRun?->ends_at?->toIso8601String(),
            'serverNowIso' => now()->toIso8601String(),
        ]);
    }

    private function loadQuestionAt(int $index, QuizAttempt $attempt): void
    {
        $sequence = $attempt->getQuestionsSequence();
        if ($sequence->isEmpty()) {
            $this->activeQuestionIndex = 0;

            return;
        }

        $clamped = max(0, min($sequence->count() - 1, $index));
        $this->activeQuestionIndex = $clamped;

        /** @var Question|null $question */
        $question = $sequence->get($clamped);
        if ($question === null) {
            return;
        }

        $existing = QuizAttemptAnswer::where('quiz_attempt_id', $attempt->id)
            ->where('question_id', $question->id)
            ->first();

        $this->selectedOptionId = $existing?->selected_option_id;
        /** @var array<int, int> $optIds */
        $optIds = is_array($existing?->selected_option_ids)
            ? array_map('intval', $existing->selected_option_ids)
            : [];
        $this->selectedOptionIds = $optIds;
        $this->textAnswer = $existing !== null ? (string) $existing->text_answer : '';
    }

    /**
     * @return Collection<int, QuestionOption>
     */
    private function getOrderedOptionsFor(QuizAttempt $attempt, Question $question): Collection
    {
        $options = $question->options;
        if ($options->isEmpty()) {
            return new Collection;
        }

        $optionsOrderMap = $attempt->options_order;
        $qId = $question->id;
        if (is_array($optionsOrderMap) && isset($optionsOrderMap[$qId]) && is_array($optionsOrderMap[$qId])) {
            /** @var array<int, int> $rawOrder */
            $rawOrder = isset($optionsOrderMap[$qId]['left']) && is_array($optionsOrderMap[$qId]['left'])
                ? $optionsOrderMap[$qId]['left']
                : $optionsOrderMap[$qId];

            $map = $options->keyBy('id');
            /** @var Collection<int, QuestionOption> $sorted */
            $sorted = new Collection;
            foreach ($rawOrder as $optId) {
                $foundOption = $map->get($optId);
                if ($foundOption !== null) {
                    $sorted->push($foundOption);
                }
            }

            if ($sorted->isNotEmpty()) {
                return $sorted;
            }
        }

        return $options->sortBy('order_position')->values();
    }

    private function resolveActiveInProgressAttempt(LiveQuizRunService $service): ?QuizAttempt
    {
        $user = $this->requireStudentUser();
        $student = $this->resolveStudent($user);

        if ($this->runId === null || $this->attemptId === null || $student === null) {
            return null;
        }

        $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->find($this->runId);

        if ($run === null) {
            return null;
        }

        $run = $service->syncExpiration($run);

        $attempt = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('live_quiz_run_id', $run->id)
            ->where('student_id', $student->id)
            ->find($this->attemptId);

        if ($attempt === null) {
            return null;
        }

        if ($run->isClosed()) {
            if ($attempt->isInProgress()) {
                $service->submitStudentAttempt($run, $attempt, true);
            }
            $this->errorMessage = __('Time has ended and your live quiz responses have been finalized.');

            return null;
        }

        if ($attempt->status !== QuizAttemptStatus::InProgress) {
            return null;
        }

        return $attempt;
    }

    private function getActiveQuestion(QuizAttempt $attempt): ?Question
    {
        $sequence = $attempt->getQuestionsSequence();

        return $sequence->get($this->activeQuestionIndex);
    }

    private function requireStudentUser(): User
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasRole(RoleName::Student->value)) {
            abort(403, __('Live classroom quizzes are restricted to student accounts.'));
        }

        return $user;
    }

    private function resolveStudent(User $user): ?Student
    {
        return Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $user->institution_id)
            ->where('user_id', $user->id)
            ->first();
    }

    private function dispatchTimerSync(LiveQuizRun $run): void
    {
        $this->dispatch(
            'student-live-quiz-sync',
            runId: $run->id,
            state: $run->state->value,
            remainingSeconds: $run->remainingSeconds(),
            endsAtIso: $run->ends_at?->toIso8601String(),
            serverNowIso: now()->toIso8601String(),
        );
    }
}
