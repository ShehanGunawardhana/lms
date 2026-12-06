<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuestionDifficulty;
use App\Enums\QuizAttemptStatus;
use App\Exports\TabularReportExport;
use App\Models\Institution;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuizAnalyticsService
{
    /**
     * Get high-level summary metrics for a quiz.
     *
     * @return array{
     *     total_attempts: int,
     *     completed_attempts: int,
     *     timed_out_attempts: int,
     *     in_progress_attempts: int,
     *     distinct_students: int,
     *     class_average_score: float,
     *     class_average_percentage: float,
     *     highest_score: float,
     *     lowest_score: float,
     *     median_score: float,
     *     pass_rate: float,
     *     average_duration_seconds: int,
     *     pending_grading_count: int,
     *     total_marks: float
     * }
     */
    public function getSummaryMetrics(Quiz $quiz): array
    {
        $allAttempts = $quiz->attempts()->get();

        $finishedAttempts = $allAttempts->filter(
            fn (QuizAttempt $a) => in_array($a->status, [QuizAttemptStatus::Completed, QuizAttemptStatus::TimedOut], true)
        );

        $distinctStudents = $finishedAttempts->pluck('user_id')->unique()->count();
        $scores = $finishedAttempts->pluck('score')->filter(fn ($s) => $s !== null)->map(fn ($s) => (float) $s)->sort()->values();

        $count = $scores->count();
        if ($count === 0) {
            $median = 0.0;
        } elseif ($count % 2 === 1) {
            $median = (float) $scores->get((int) floor($count / 2));
        } else {
            $mid = (int) ($count / 2);
            $median = round(((float) $scores->get($mid - 1) + (float) $scores->get($mid)) / 2, 2);
        }

        $passedCount = $finishedAttempts->where('passed', true)->count();
        $passRate = $finishedAttempts->isNotEmpty()
            ? round(($passedCount / $finishedAttempts->count()) * 100, 1)
            : 0.0;

        $avgScore = $finishedAttempts->isNotEmpty() ? (float) $finishedAttempts->avg('score') : 0.0;
        $avgPercentage = $finishedAttempts->isNotEmpty() ? (float) $finishedAttempts->avg('percentage') : 0.0;
        $highestScore = $scores->isNotEmpty() ? (float) $scores->last() : 0.0;
        $lowestScore = $scores->isNotEmpty() ? (float) $scores->first() : 0.0;
        $avgDuration = $finishedAttempts->isNotEmpty() ? (int) round((float) $finishedAttempts->avg('time_spent_seconds')) : 0;
        $pendingGrading = $finishedAttempts->where('is_fully_graded', false)->count();

        return [
            'total_attempts' => $allAttempts->count(),
            'completed_attempts' => $allAttempts->where('status', QuizAttemptStatus::Completed)->count(),
            'timed_out_attempts' => $allAttempts->where('status', QuizAttemptStatus::TimedOut)->count(),
            'in_progress_attempts' => $allAttempts->where('status', QuizAttemptStatus::InProgress)->count(),
            'distinct_students' => $distinctStudents,
            'class_average_score' => round($avgScore, 2),
            'class_average_percentage' => round($avgPercentage, 1),
            'highest_score' => round($highestScore, 2),
            'lowest_score' => round($lowestScore, 2),
            'median_score' => $median,
            'pass_rate' => $passRate,
            'average_duration_seconds' => $avgDuration,
            'pending_grading_count' => $pendingGrading,
            'total_marks' => (float) $quiz->total_marks,
        ];
    }

    /**
     * Get performance breakdown grouped by question difficulty (Easy, Medium, Hard).
     *
     * @return array<string, array{
     *     difficulty: string,
     *     label: string,
     *     question_count: int,
     *     total_allocated_marks: float,
     *     total_responses: int,
     *     correct_responses: int,
     *     accuracy_percentage: float,
     *     average_marks_earned: float,
     *     total_marks_earned: float,
     *     max_possible_marks: float
     * }>
     */
    public function getDifficultyBreakdown(Quiz $quiz): array
    {
        $quizQuestions = $quiz->quizQuestions()->with('question')->get();

        $finishedAttemptIds = $quiz->attempts()
            ->whereIn('status', [QuizAttemptStatus::Completed, QuizAttemptStatus::TimedOut])
            ->pluck('id');

        $answers = QuizAttemptAnswer::whereIn('quiz_attempt_id', $finishedAttemptIds)
            ->with('question')
            ->get();

        $results = [];

        foreach (QuestionDifficulty::cases() as $difficulty) {
            $matchingQQs = $quizQuestions->filter(
                fn ($qq) => $qq->question && $qq->question->difficulty === $difficulty
            );

            $questionIds = $matchingQQs->pluck('question_id')->all();
            $allocatedMarks = (float) $matchingQQs->sum(fn ($qq) => $qq->getEffectiveMarks());

            $relevantAnswers = $answers->whereIn('question_id', $questionIds);
            $totalResponses = $relevantAnswers->count();
            $correctResponses = $relevantAnswers->where('is_correct', true)->count();
            $totalMarksEarned = (float) $relevantAnswers->sum(fn ($a) => (float) ($a->marks_awarded ?? 0.0));

            // Compute total potential marks for all answered attempts
            $maxPossibleMarks = 0.0;
            foreach ($relevantAnswers as $ans) {
                $qq = $matchingQQs->firstWhere('question_id', $ans->question_id);
                $maxPossibleMarks += $qq ? $qq->getEffectiveMarks() : 0.0;
            }

            $accuracy = 0.0;
            if ($maxPossibleMarks > 0.0) {
                $accuracy = round(($totalMarksEarned / $maxPossibleMarks) * 100, 1);
            } elseif ($totalResponses > 0) {
                $accuracy = round(($correctResponses / $totalResponses) * 100, 1);
            }

            $avgMarksEarned = $totalResponses > 0
                ? round($totalMarksEarned / $totalResponses, 2)
                : 0.0;

            $results[$difficulty->value] = [
                'difficulty' => $difficulty->value,
                'label' => $difficulty->label(),
                'question_count' => $matchingQQs->count(),
                'total_allocated_marks' => $allocatedMarks,
                'total_responses' => $totalResponses,
                'correct_responses' => $correctResponses,
                'accuracy_percentage' => max(0.0, min(100.0, $accuracy)),
                'average_marks_earned' => $avgMarksEarned,
                'total_marks_earned' => round($totalMarksEarned, 2),
                'max_possible_marks' => round($maxPossibleMarks, 2),
            ];
        }

        return $results;
    }

    /**
     * Get item analysis for each question in the quiz.
     *
     * @return array<int, array{
     *     quiz_question_id: int,
     *     question_id: int,
     *     order_position: int,
     *     title: string,
     *     question_text: string,
     *     type: string,
     *     type_label: string,
     *     difficulty: string,
     *     difficulty_label: string,
     *     max_marks: float,
     *     total_responses: int,
     *     correct_count: int,
     *     partial_count: int,
     *     incorrect_count: int,
     *     success_rate: float,
     *     average_marks: float,
     *     options_distribution: array<int, array{
     *         option_id: int,
     *         option_text: string,
     *         is_correct: bool,
     *         chosen_count: int,
     *         percentage: float
     *     }>
     * }>
     */
    public function getQuestionAnalysis(Quiz $quiz): array
    {
        $quizQuestions = $quiz->quizQuestions()
            ->with(['question.options'])
            ->orderBy('order_position')
            ->get();

        $finishedAttemptIds = $quiz->attempts()
            ->whereIn('status', [QuizAttemptStatus::Completed, QuizAttemptStatus::TimedOut])
            ->pluck('id');

        $answers = QuizAttemptAnswer::whereIn('quiz_attempt_id', $finishedAttemptIds)
            ->get();

        $analysis = [];

        foreach ($quizQuestions as $qq) {
            $question = $qq->question;
            if (! $question) {
                continue;
            }

            $qAnswers = $answers->where('question_id', $question->id);
            $totalResponses = $qAnswers->count();
            $correctCount = $qAnswers->where('is_correct', true)->count();
            $partialCount = $qAnswers->filter(
                fn ($a) => ($a->marks_awarded ?? 0.0) > 0.0 && ! $a->is_correct
            )->count();
            $incorrectCount = $qAnswers->filter(
                fn ($a) => ($a->marks_awarded ?? 0.0) <= 0.0 && $a->is_correct === false
            )->count();

            $maxMarks = $qq->getEffectiveMarks();
            $totalMarksEarned = (float) $qAnswers->sum(fn ($a) => (float) ($a->marks_awarded ?? 0.0));
            $maxPossible = $totalResponses * $maxMarks;

            $successRate = 0.0;
            if ($maxPossible > 0.0) {
                $successRate = round(($totalMarksEarned / $maxPossible) * 100, 1);
            } elseif ($totalResponses > 0) {
                $successRate = round(($correctCount / $totalResponses) * 100, 1);
            }

            $avgMarks = $totalResponses > 0
                ? round($totalMarksEarned / $totalResponses, 2)
                : 0.0;

            // Compute option choice distribution for choice questions
            $optionsDist = [];
            if ($question->options->isNotEmpty()) {
                foreach ($question->options as $opt) {
                    $chosenCount = 0;
                    foreach ($qAnswers as $ans) {
                        if ($ans->selected_option_id === $opt->id) {
                            $chosenCount++;
                        } elseif (! empty($ans->selected_option_ids) && in_array($opt->id, $ans->selected_option_ids, true)) {
                            $chosenCount++;
                        }
                    }

                    $optPct = $totalResponses > 0
                        ? round(($chosenCount / $totalResponses) * 100, 1)
                        : 0.0;

                    $optionsDist[] = [
                        'option_id' => $opt->id,
                        'option_text' => $opt->option_text ?? 'Option #'.$opt->id,
                        'is_correct' => (bool) $opt->is_correct,
                        'chosen_count' => $chosenCount,
                        'percentage' => $optPct,
                    ];
                }
            }

            $analysis[] = [
                'quiz_question_id' => $qq->id,
                'question_id' => $question->id,
                'order_position' => $qq->order_position,
                'title' => $question->title,
                'question_text' => $question->question_text,
                'type' => $question->type->value,
                'type_label' => $question->type->label(),
                'difficulty' => $question->difficulty->value,
                'difficulty_label' => $question->difficulty->label(),
                'max_marks' => $maxMarks,
                'total_responses' => $totalResponses,
                'correct_count' => $correctCount,
                'partial_count' => $partialCount,
                'incorrect_count' => $incorrectCount,
                'success_rate' => max(0.0, min(100.0, $successRate)),
                'average_marks' => $avgMarks,
                'options_distribution' => $optionsDist,
            ];
        }

        return $analysis;
    }

    /**
     * Get per-student results list with ranking, best attempt, and filters.
     *
     * @return Collection<int, array{
     *     user_id: int,
     *     student_id: int|null,
     *     name: string,
     *     email: string,
     *     admission_number: string|null,
     *     attempts_count: int,
     *     best_score: float,
     *     best_percentage: float,
     *     total_marks: float,
     *     is_passed: bool,
     *     latest_attempt_id: int,
     *     latest_attempt_number: int,
     *     latest_status: string,
     *     latest_status_label: string,
     *     latest_completed_at: string|null,
     *     latest_time_spent_seconds: int,
     *     is_fully_graded: bool,
     *     reward_sticker: string|null
     * }>
     */
    public function getStudentResults(
        Quiz $quiz,
        ?string $search = null,
        ?string $statusFilter = 'all',
        string $sortBy = 'best_score',
        string $sortDir = 'desc'
    ): Collection {
        $attempts = $quiz->attempts()
            ->with(['user', 'student'])
            ->get();

        $grouped = $attempts->groupBy('user_id');

        $students = collect();

        foreach ($grouped as $userId => $userAttempts) {
            /** @var Collection<int, QuizAttempt> $userAttempts */
            $first = $userAttempts->first();
            if (! $first) {
                continue;
            }

            $user = $first->user;
            if (! $user) {
                continue;
            }

            // Student linked profile
            $student = $first->student;

            $finished = $userAttempts->filter(
                fn (QuizAttempt $a) => in_array($a->status, [QuizAttemptStatus::Completed, QuizAttemptStatus::TimedOut], true)
            );

            // Best attempt by score
            /** @var QuizAttempt|null $bestAttempt */
            $bestAttempt = $finished->sortByDesc('score')->first() ?? $userAttempts->sortByDesc('score')->first();

            // Latest attempt
            /** @var QuizAttempt $latestAttempt */
            $latestAttempt = $userAttempts->sortByDesc('created_at')->first() ?? $first;

            $bestScore = (float) ($bestAttempt && $bestAttempt->score !== null ? $bestAttempt->score : 0.0);
            $bestPercentage = (float) ($bestAttempt && $bestAttempt->percentage !== null ? $bestAttempt->percentage : 0.0);
            $isPassed = (bool) ($bestAttempt && $bestAttempt->passed !== null ? $bestAttempt->passed : false);
            $isFullyGraded = $userAttempts->every(fn (QuizAttempt $a) => $a->is_fully_graded);

            // Filter by search
            if ($search !== null && trim($search) !== '') {
                $term = mb_strtolower(trim($search));
                $nameMatches = str_contains(mb_strtolower($user->name), $term);
                $emailMatches = str_contains(mb_strtolower($user->email), $term);
                $codeMatches = $student && str_contains(mb_strtolower((string) $student->student_code), $term);

                if (! $nameMatches && ! $emailMatches && ! $codeMatches) {
                    continue;
                }
            }

            // Filter by status
            if ($statusFilter === 'passed' && ! $isPassed) {
                continue;
            }
            if ($statusFilter === 'failed' && ($isPassed || $finished->isEmpty())) {
                continue;
            }
            if ($statusFilter === 'pending' && $isFullyGraded) {
                continue;
            }

            $students->push([
                'user_id' => (int) $userId,
                'student_id' => $student?->id,
                'name' => $user->name,
                'email' => $user->email,
                'admission_number' => $student?->student_code,
                'attempts_count' => $userAttempts->count(),
                'best_score' => round($bestScore, 2),
                'best_percentage' => round($bestPercentage, 1),
                'total_marks' => (float) ($bestAttempt && $bestAttempt->total_marks !== null ? $bestAttempt->total_marks : $quiz->total_marks),
                'is_passed' => $isPassed,
                'latest_attempt_id' => (int) $latestAttempt->id,
                'latest_attempt_number' => (int) $latestAttempt->attempt_number,
                'latest_status' => $latestAttempt->status->value,
                'latest_status_label' => $latestAttempt->status->label(),
                'latest_completed_at' => $latestAttempt->completed_at?->format('M j, Y H:i'),
                'latest_time_spent_seconds' => (int) $latestAttempt->time_spent_seconds,
                'is_fully_graded' => $isFullyGraded,
                'reward_sticker' => $bestAttempt ? $bestAttempt->reward_sticker : null,
            ]);
        }

        // Sorting
        $isDesc = strtolower($sortDir) === 'desc';

        return $students->sortBy(function (array $item) use ($sortBy) {
            return match ($sortBy) {
                'name' => mb_strtolower($item['name']),
                'attempts_count' => $item['attempts_count'],
                'percentage' => $item['best_percentage'],
                'date' => $item['latest_completed_at'] ?? '',
                default => $item['best_score'],
            };
        }, SORT_REGULAR, $isDesc)->values();
    }

    /**
     * Generate streamed CSV file download of student quiz results.
     */
    public function exportStudentResultsCsv(Quiz $quiz): StreamedResponse
    {
        $table = $this->buildStudentExportTable($quiz);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="quiz-%d-analytics-%s.csv"', $quiz->id, now()->format('Ymd-His')),
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return new StreamedResponse(function () use ($table) {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            // CSV Header Row
            fputcsv($handle, $table['headings']);

            foreach ($table['rows'] as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Download an Excel workbook (.xlsx) of student quiz results & analytics.
     */
    public function exportStudentResultsXlsx(Quiz $quiz): BinaryFileResponse
    {
        $table = $this->buildStudentExportTable($quiz);

        return Excel::download(
            new TabularReportExport(
                $table['headings'],
                $table['rows'],
                (string) __('Quiz Results - :title', ['title' => $quiz->title]),
            ),
            sprintf('quiz-%d-analytics-%s.xlsx', $quiz->id, now()->format('Ymd-His')),
        );
    }

    /**
     * Stream a PDF download of student quiz results & analytics.
     */
    public function exportStudentResultsPdf(Quiz $quiz): StreamedResponse
    {
        $table = $this->buildStudentExportTable($quiz);
        $institution = Institution::query()->find($quiz->institution_id);
        $quiz->loadMissing('schoolClass');

        $studentCount = count($table['rows']);
        $passRate = $studentCount > 0 ? round(($table['passCount'] / $studentCount) * 100, 1) : 0.0;

        $filterParts = array_filter([
            $quiz->schoolClass !== null ? __('Class: :c', ['c' => $quiz->schoolClass->title]) : null,
            __('Total Marks: :m', ['m' => number_format((float) $quiz->total_marks, 1)]),
        ]);

        $pdf = Pdf::loadView('pdf.tabular-report', [
            'institutionName' => $institution !== null ? $institution->name : (string) config('app.name', 'EduPortal'),
            'title' => (string) __('Quiz Analytics: :title', ['title' => $quiz->title]),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'filterSummary' => implode(' | ', $filterParts),
            'kpis' => [
                ['label' => (string) __('Students'), 'value' => $studentCount],
                ['label' => (string) __('Passed'), 'value' => $table['passCount'], 'color' => '#059669'],
                ['label' => (string) __('Pass Rate'), 'value' => "{$passRate}%", 'color' => '#4f46e5'],
                ['label' => (string) __('Average Score'), 'value' => "{$table['avgPercentage']}%"],
            ],
            'headings' => $table['headings'],
            'rows' => $table['rows'],
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, sprintf('quiz-%d-analytics-%s.pdf', $quiz->id, now()->format('Ymd-His')), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Build normalized headings, rows, and summary metrics for quiz result exports.
     *
     * @return array{
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     passCount: int,
     *     avgPercentage: float
     * }
     */
    private function buildStudentExportTable(Quiz $quiz): array
    {
        $students = $this->getStudentResults($quiz, sortBy: 'best_score', sortDir: 'desc');

        $headings = [
            'Student Name',
            'Email',
            'Admission No',
            'Attempts Count',
            'Best Score',
            'Total Quiz Marks',
            'Percentage (%)',
            'Result Status',
            'Latest Attempt Status',
            'Latest Completed At',
            'Time Spent (seconds)',
            'Grading Status',
        ];

        $rows = [];
        $passCount = 0;
        $sumPct = 0.0;

        foreach ($students as $row) {
            if ($row['is_passed']) {
                $passCount++;
            }
            $sumPct += (float) $row['best_percentage'];

            $rows[] = [
                (string) $row['name'],
                (string) $row['email'],
                (string) ($row['admission_number'] ?? 'N/A'),
                (int) $row['attempts_count'],
                (float) $row['best_score'],
                (float) $row['total_marks'],
                $row['best_percentage'].'%',
                $row['is_passed'] ? 'PASSED' : 'NOT PASSED',
                (string) $row['latest_status_label'],
                (string) ($row['latest_completed_at'] ?? 'N/A'),
                (int) $row['latest_time_spent_seconds'],
                $row['is_fully_graded'] ? 'Fully Graded' : 'Pending Manual Review',
            ];
        }

        $count = count($rows);

        return [
            'headings' => $headings,
            'rows' => $rows,
            'passCount' => $passCount,
            'avgPercentage' => $count > 0 ? round($sumPct / $count, 1) : 0.0,
        ];
    }
}
