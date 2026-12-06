<?php

declare(strict_types=1);

namespace App\Livewire\Teacher;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\InstitutionContext;
use App\Services\QuizAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class QuizAnalytics extends Component
{
    use AuthorizesRequests;

    public Quiz $quiz;

    public string $activeTab = 'summary'; // 'summary', 'students', 'questions', 'difficulty'

    public string $search = '';

    public string $statusFilter = 'all'; // 'all', 'passed', 'failed', 'pending'

    public string $sortBy = 'best_score';

    public string $sortDir = 'desc';

    // Detailed Attempt Inspection Modal
    public bool $showAttemptModal = false;

    public ?int $selectedAttemptId = null;

    public ?QuizAttempt $selectedAttempt = null;

    /**
     * @var array<string, mixed>
     */
    protected $queryString = [
        'activeTab' => ['except' => 'summary', 'as' => 'tab'],
        'search' => ['except' => ''],
        'statusFilter' => ['except' => 'all', 'as' => 'status'],
        'sortBy' => ['except' => 'best_score', 'as' => 'sort'],
        'sortDir' => ['except' => 'desc', 'as' => 'dir'],
    ];

    public function mount(Quiz $quiz): void
    {
        $this->quiz = $quiz;

        $contextId = app(InstitutionContext::class)->id();
        abort_if($this->quiz->institution_id !== $contextId, 404);

        $this->authorize('viewAnalytics', $this->quiz);
    }

    public function setActiveTab(string $tab): void
    {
        if (in_array($tab, ['summary', 'students', 'questions', 'difficulty'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function setSort(string $field): void
    {
        if ($this->sortBy === $field) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $field;
            $this->sortDir = in_array($field, ['name', 'date'], true) ? 'asc' : 'desc';
        }
    }

    public function viewAttempt(int $attemptId): void
    {
        $attempt = QuizAttempt::with([
            'user',
            'student',
            'answers.question.options',
            'answers.selectedOption',
        ])
            ->where('quiz_id', $this->quiz->id)
            ->where('institution_id', $this->quiz->institution_id)
            ->find($attemptId);

        if ($attempt) {
            $this->selectedAttemptId = $attemptId;
            $this->selectedAttempt = $attempt;
            $this->showAttemptModal = true;
        }
    }

    public function closeAttemptModal(): void
    {
        $this->showAttemptModal = false;
        $this->selectedAttemptId = null;
        $this->selectedAttempt = null;
    }

    public function exportCsv(): StreamedResponse
    {
        /** @var QuizAnalyticsService $analyticsService */
        $analyticsService = app(QuizAnalyticsService::class);

        return $analyticsService->exportStudentResultsCsv($this->quiz);
    }

    public function exportXlsx(): BinaryFileResponse
    {
        /** @var QuizAnalyticsService $analyticsService */
        $analyticsService = app(QuizAnalyticsService::class);

        return $analyticsService->exportStudentResultsXlsx($this->quiz);
    }

    public function exportPdf(): StreamedResponse
    {
        /** @var QuizAnalyticsService $analyticsService */
        $analyticsService = app(QuizAnalyticsService::class);

        return $analyticsService->exportStudentResultsPdf($this->quiz);
    }

    public function render(): View
    {
        /** @var QuizAnalyticsService $analyticsService */
        $analyticsService = app(QuizAnalyticsService::class);

        $summary = $analyticsService->getSummaryMetrics($this->quiz);
        $difficulty = $analyticsService->getDifficultyBreakdown($this->quiz);
        $questions = $analyticsService->getQuestionAnalysis($this->quiz);
        $students = $analyticsService->getStudentResults(
            $this->quiz,
            $this->search,
            $this->statusFilter,
            $this->sortBy,
            $this->sortDir
        );

        return view('livewire.teacher.quiz-analytics', [
            'summary' => $summary,
            'difficulty' => $difficulty,
            'questions' => $questions,
            'students' => $students,
        ]);
    }
}
