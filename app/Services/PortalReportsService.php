<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\QuestionDifficulty;
use App\Enums\QuizAttemptStatus;
use App\Exports\TabularReportExport;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Enrollment;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Support\Scopes\InstitutionScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalReportsService
{
    public function __construct(
        private QuizAnalyticsService $quizAnalyticsService,
    ) {}

    /**
     * Build assignment completion rows and summary KPIs across filtered classes/assignments (§13).
     *
     * @return array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis: list<array{label: string, value: string|int, color?: string}>,
     *     filters: list<string>
     * }
     */
    public function buildAssignmentCompletionReport(
        int $institutionId,
        ?int $classId = null,
        ?int $assignmentId = null,
        string $statusFilter = 'all',
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): array {
        $assignments = Assignment::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass'])
            ->where('institution_id', $institutionId)
            ->whereIn('status', [AssignmentStatus::Published->value, AssignmentStatus::Closed->value])
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId))
            ->when($assignmentId !== null, fn ($q) => $q->where('id', $assignmentId))
            ->when($teacherId !== null, static fn ($q) => $q->whereHas('schoolClass', static fn ($cq) => $cq->where('teacher_id', $teacherId)))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('deadline', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('deadline', '<=', $toDate))
            ->orderByDesc('deadline')
            ->get();

        $cleanSearch = strtolower(trim((string) $search));

        $headings = [
            (string) __('Assignment'),
            (string) __('Class'),
            (string) __('Student Code'),
            (string) __('Student Name'),
            (string) __('Deadline'),
            (string) __('Status'),
            (string) __('Marks'),
            (string) __('Submitted At'),
        ];

        $rows = [];
        $totalExpected = 0;
        $completedCount = 0;
        $gradedCount = 0;
        $lateCount = 0;
        $missingCount = 0;

        foreach ($assignments as $assignment) {
            /** @var EloquentCollection<int, Enrollment> $enrollments */
            $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->with(['student' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class)])
                ->where('institution_id', $institutionId)
                ->where('class_id', $assignment->class_id)
                ->where('status', EnrollmentStatus::Active->value)
                ->get();

            $submissions = AssignmentSubmission::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('assignment_id', $assignment->id)
                ->orderByDesc('version')
                ->get()
                ->unique('student_id')
                ->keyBy('student_id');

            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;
                if ($student === null || $student->isSuspended() || $student->hasLeft()) {
                    continue;
                }

                if ($cleanSearch !== '') {
                    $haystack = strtolower($student->full_name.' '.$student->student_code.' '.$assignment->title.' '.($assignment->schoolClass->title ?? ''));
                    if (! str_contains($haystack, $cleanSearch)) {
                        continue;
                    }
                }

                /** @var AssignmentSubmission|null $submission */
                $submission = $submissions->get($student->id);
                $status = $submission !== null ? $submission->status : AssignmentSubmissionStatus::NotSubmitted;

                if ($statusFilter !== 'all' && $status->value !== $statusFilter) {
                    continue;
                }

                $totalExpected++;
                if (in_array($status, [AssignmentSubmissionStatus::Submitted, AssignmentSubmissionStatus::Late, AssignmentSubmissionStatus::Graded], true)) {
                    $completedCount++;
                }
                if ($status === AssignmentSubmissionStatus::Graded) {
                    $gradedCount++;
                }
                if ($status === AssignmentSubmissionStatus::Late || ($submission !== null && $submission->is_late)) {
                    $lateCount++;
                }
                if ($status === AssignmentSubmissionStatus::NotSubmitted) {
                    $missingCount++;
                }

                $marksLabel = ($submission !== null && $submission->marks !== null)
                    ? "{$submission->marks} / {$assignment->total_marks}"
                    : '—';

                $rows[] = [
                    $assignment->title,
                    (string) ($assignment->schoolClass->title ?? 'N/A'),
                    $student->student_code,
                    $student->full_name,
                    $assignment->deadline->format('Y-m-d H:i'),
                    $status->label(),
                    $marksLabel,
                    $submission?->submitted_at?->format('Y-m-d H:i') ?? '—',
                ];
            }
        }

        $completionRate = $totalExpected > 0 ? round(($completedCount / $totalExpected) * 100, 1) : 0.0;

        $filters = [];
        if ($statusFilter !== 'all') {
            $filters[] = __('Status: :s', ['s' => ucfirst(str_replace('_', ' ', $statusFilter))]);
        }
        if ($fromDate !== null && $fromDate !== '') {
            $filters[] = __('From: :d', ['d' => $fromDate]);
        }
        if ($toDate !== null && $toDate !== '') {
            $filters[] = __('To: :d', ['d' => $toDate]);
        }
        if ($cleanSearch !== '') {
            $filters[] = __('Search: :q', ['q' => trim((string) $search)]);
        }

        return [
            'title' => (string) __('Assignment Completion Report'),
            'headings' => $headings,
            'rows' => $rows,
            'kpis' => [
                ['label' => (string) __('Expected Submissions'), 'value' => $totalExpected],
                ['label' => (string) __('Completed'), 'value' => $completedCount, 'color' => '#059669'],
                ['label' => (string) __('Graded'), 'value' => $gradedCount, 'color' => '#4f46e5'],
                ['label' => (string) __('Late'), 'value' => $lateCount, 'color' => '#d97706'],
                ['label' => (string) __('Missing'), 'value' => $missingCount, 'color' => '#e11d48'],
                ['label' => (string) __('Completion Rate'), 'value' => "{$completionRate}%"],
            ],
            'filters' => $filters,
        ];
    }

    /**
     * Build quiz results and question difficulty report across institution quizzes (§13).
     *
     * @return array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis: list<array{label: string, value: string|int, color?: string}>,
     *     filters: list<string>
     * }
     */
    public function buildQuizReport(
        int $institutionId,
        string $mode = 'overview',
        ?int $classId = null,
        ?int $quizId = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): array {
        $quizzes = Quiz::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass'])
            ->where('institution_id', $institutionId)
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId))
            ->when($quizId !== null, fn ($q) => $q->where('id', $quizId))
            ->when($teacherId !== null, static fn ($q) => $q->where('created_by', $teacherId))
            ->orderByDesc('id')
            ->get();

        $cleanSearch = strtolower(trim((string) $search));
        $rows = [];
        $filters = [__('Mode: :m', ['m' => ucfirst($mode)])];
        if ($cleanSearch !== '') {
            $filters[] = __('Search: :q', ['q' => trim((string) $search)]);
        }

        if ($mode === 'attempts') {
            $headings = [
                (string) __('Quiz'),
                (string) __('Class'),
                (string) __('Student Code'),
                (string) __('Student Name'),
                (string) __('Attempt #'),
                (string) __('Score'),
                (string) __('Percentage'),
                (string) __('Outcome'),
                (string) __('Completed At'),
            ];

            $quizIds = $quizzes->pluck('id')->all();
            $attempts = $quizIds !== []
                ? QuizAttempt::withoutGlobalScope(InstitutionScope::class)
                    ->with(['quiz.schoolClass', 'user', 'student'])
                    ->where('institution_id', $institutionId)
                    ->whereIn('quiz_id', $quizIds)
                    ->whereIn('status', [QuizAttemptStatus::Completed->value, QuizAttemptStatus::TimedOut->value])
                    ->latest('completed_at')
                    ->get()
                : collect();

            $passedCount = 0;
            $sumPct = 0.0;

            foreach ($attempts as $attempt) {
                $studentName = $attempt->student !== null
                    ? $attempt->student->full_name
                    : ($attempt->user !== null ? $attempt->user->name : 'Student');
                $studentCode = $attempt->student !== null ? $attempt->student->student_code : 'N/A';
                $quizTitle = $attempt->quiz !== null ? $attempt->quiz->title : 'Quiz';
                $classTitle = ($attempt->quiz !== null && $attempt->quiz->schoolClass !== null)
                    ? $attempt->quiz->schoolClass->title
                    : 'Standalone';

                if ($cleanSearch !== '') {
                    $haystack = strtolower("{$studentName} {$studentCode} {$quizTitle} {$classTitle}");
                    if (! str_contains($haystack, $cleanSearch)) {
                        continue;
                    }
                }

                if ($attempt->passed) {
                    $passedCount++;
                }
                $sumPct += (float) $attempt->percentage;

                $rows[] = [
                    $quizTitle,
                    $classTitle,
                    $studentCode,
                    $studentName,
                    (int) $attempt->attempt_number,
                    number_format((float) $attempt->score, 1).' / '.number_format((float) $attempt->total_marks, 1),
                    number_format((float) $attempt->percentage, 1).'%',
                    $attempt->passed ? (string) __('Passed') : (string) __('Not Passed'),
                    $attempt->completed_at?->format('Y-m-d H:i') ?? '—',
                ];
            }

            $attemptCount = count($rows);
            $avgPct = $attemptCount > 0 ? round($sumPct / $attemptCount, 1) : 0.0;
            $passRate = $attemptCount > 0 ? round(($passedCount / $attemptCount) * 100, 1) : 0.0;

            return [
                'title' => (string) __('Quiz Student Results Report'),
                'headings' => $headings,
                'rows' => $rows,
                'kpis' => [
                    ['label' => (string) __('Completed Attempts'), 'value' => $attemptCount],
                    ['label' => (string) __('Passed'), 'value' => $passedCount, 'color' => '#059669'],
                    ['label' => (string) __('Pass Rate'), 'value' => "{$passRate}%", 'color' => '#4f46e5'],
                    ['label' => (string) __('Average Score'), 'value' => "{$avgPct}%"],
                ],
                'filters' => $filters,
            ];
        }

        if ($mode === 'difficulty') {
            $headings = [
                (string) __('Quiz'),
                (string) __('Class'),
                (string) __('Difficulty'),
                (string) __('Questions'),
                (string) __('Responses'),
                (string) __('Correct'),
                (string) __('Accuracy %'),
                (string) __('Avg Marks'),
            ];

            $totalResponses = 0;
            $totalCorrect = 0;

            foreach ($quizzes as $quiz) {
                if ($cleanSearch !== '' && ! str_contains(strtolower($quiz->title.' '.($quiz->schoolClass->title ?? '')), $cleanSearch)) {
                    continue;
                }

                $breakdown = $this->quizAnalyticsService->getDifficultyBreakdown($quiz);
                foreach (QuestionDifficulty::cases() as $diff) {
                    $item = $breakdown[$diff->value] ?? null;
                    if ($item === null || $item['question_count'] === 0) {
                        continue;
                    }

                    $totalResponses += $item['total_responses'];
                    $totalCorrect += $item['correct_responses'];

                    $rows[] = [
                        $quiz->title,
                        (string) ($quiz->schoolClass->title ?? 'Standalone'),
                        $item['label'],
                        $item['question_count'],
                        $item['total_responses'],
                        $item['correct_responses'],
                        number_format($item['accuracy_percentage'], 1).'%',
                        number_format($item['average_marks_earned'], 2),
                    ];
                }
            }

            $overallAcc = $totalResponses > 0 ? round(($totalCorrect / $totalResponses) * 100, 1) : 0.0;

            return [
                'title' => (string) __('Quiz Question Difficulty Breakdown'),
                'headings' => $headings,
                'rows' => $rows,
                'kpis' => [
                    ['label' => (string) __('Difficulty Groups'), 'value' => count($rows)],
                    ['label' => (string) __('Total Responses'), 'value' => $totalResponses],
                    ['label' => (string) __('Correct Responses'), 'value' => $totalCorrect, 'color' => '#059669'],
                    ['label' => (string) __('Overall Accuracy'), 'value' => "{$overallAcc}%", 'color' => '#4f46e5'],
                ],
                'filters' => $filters,
            ];
        }

        // Default 'overview' mode
        $headings = [
            (string) __('Quiz'),
            (string) __('Class'),
            (string) __('Mode'),
            (string) __('Total Marks'),
            (string) __('Finished Attempts'),
            (string) __('Students'),
            (string) __('Avg Score %'),
            (string) __('Pass Rate %'),
            (string) __('Pending Grading'),
        ];

        $totalAttempts = 0;
        $totalPending = 0;

        foreach ($quizzes as $quiz) {
            if ($cleanSearch !== '' && ! str_contains(strtolower($quiz->title.' '.($quiz->schoolClass->title ?? '')), $cleanSearch)) {
                continue;
            }

            $metrics = $this->quizAnalyticsService->getSummaryMetrics($quiz);
            $finished = $metrics['completed_attempts'] + $metrics['timed_out_attempts'];
            $totalAttempts += $finished;
            $totalPending += $metrics['pending_grading_count'];

            $rows[] = [
                $quiz->title,
                (string) ($quiz->schoolClass->title ?? 'Standalone'),
                $quiz->mode->label(),
                number_format($metrics['total_marks'], 1),
                $finished,
                $metrics['distinct_students'],
                number_format($metrics['class_average_percentage'], 1).'%',
                number_format($metrics['pass_rate'], 1).'%',
                $metrics['pending_grading_count'],
            ];
        }

        $totalDifficultyItems = $quizzes->isNotEmpty()
            ? QuizAttemptAnswer::whereIn(
                'quiz_attempt_id',
                QuizAttempt::whereIn('quiz_id', $quizzes->pluck('id'))->pluck('id')
            )->count()
            : 0;

        return [
            'title' => (string) __('Quiz Results & Performance Overview'),
            'headings' => $headings,
            'rows' => $rows,
            'kpis' => [
                ['label' => (string) __('Quizzes Analyzed'), 'value' => count($rows)],
                ['label' => (string) __('Completed Attempts'), 'value' => $totalAttempts, 'color' => '#4f46e5'],
                ['label' => (string) __('Question Responses'), 'value' => $totalDifficultyItems],
                ['label' => (string) __('Pending Manual Review'), 'value' => $totalPending, 'color' => '#d97706'],
            ],
            'filters' => $filters,
        ];
    }

    /**
     * Build free-card concession list report with filters and summary KPIs (§5.4, §13).
     *
     * @return array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis: list<array{label: string, value: string|int, color?: string}>,
     *     filters: list<string>
     * }
     */
    public function buildFreeCardReport(
        int $institutionId,
        string $status = 'active',
        string $type = 'all',
        ?int $classId = null,
        bool $onlyReviewDue = false,
        ?string $search = null,
    ): array {
        $cleanSearch = trim((string) $search);

        $cards = FreeCard::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'student' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'schoolClass',
                'grantedBy',
            ])
            ->where('institution_id', $institutionId)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type !== 'all', fn ($q) => $q->where('type', $type))
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId))
            ->when($onlyReviewDue, static function ($q): void {
                $q->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
                    ->whereNotNull('review_on')
                    ->whereDate('review_on', '<=', now()->addDays(14)->toDateString());
            })
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->where('reason', 'like', $like)
                        ->orWhereHas('student', static function ($stq) use ($like): void {
                            $stq->withoutGlobalScope(InstitutionScope::class)
                                ->where('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhere('student_code', 'like', $like);
                        });
                });
            })
            ->latest('id')
            ->get();

        $headings = [
            (string) __('Student Code'),
            (string) __('Student Name'),
            (string) __('Card Type'),
            (string) __('Status'),
            (string) __('Class Scope'),
            (string) __('Reason'),
            (string) __('Granted By'),
            (string) __('Starts On'),
            (string) __('Review On'),
            (string) __('Expires On'),
        ];

        $rows = [];
        $activeCount = 0;
        $fullCount = 0;
        $halfCount = 0;
        $reviewDueCount = 0;

        $reviewCutoff = now()->addDays(14)->startOfDay();

        foreach ($cards as $card) {
            if ($card->status === FreeCardStatus::Active) {
                $activeCount++;
            }
            if ($card->type === FreeCardType::Full) {
                $fullCount++;
            } else {
                $halfCount++;
            }
            if (
                in_array($card->status, [FreeCardStatus::Active, FreeCardStatus::UnderReview], true)
                && $card->review_on !== null
                && $card->review_on->startOfDay()->lte($reviewCutoff)
            ) {
                $reviewDueCount++;
            }

            $rows[] = [
                $card->student !== null ? $card->student->student_code : 'N/A',
                $card->student !== null ? $card->student->full_name : 'Student',
                $card->type->label(),
                $card->status->label(),
                $card->schoolClass !== null ? $card->schoolClass->title : (string) __('All Enrolled Classes'),
                $card->reason,
                $card->grantedBy !== null ? $card->grantedBy->name : __('System'),
                $card->starts_on->format('Y-m-d'),
                $card->review_on !== null ? $card->review_on->format('Y-m-d') : '—',
                $card->expires_on !== null ? $card->expires_on->format('Y-m-d') : '—',
            ];
        }

        $filters = [];
        if ($status !== 'all') {
            $filters[] = __('Status: :s', ['s' => ucfirst(str_replace('_', ' ', $status))]);
        }
        if ($type !== 'all') {
            $filters[] = __('Type: :t', ['t' => ucfirst($type)]);
        }
        if ($onlyReviewDue) {
            $filters[] = __('Review Due Only');
        }
        if ($cleanSearch !== '') {
            $filters[] = __('Search: :q', ['q' => $cleanSearch]);
        }

        return [
            'title' => (string) __('Free-Card Concession List'),
            'headings' => $headings,
            'rows' => $rows,
            'kpis' => [
                ['label' => (string) __('Matched Cards'), 'value' => $cards->count()],
                ['label' => (string) __('Active'), 'value' => $activeCount, 'color' => '#059669'],
                ['label' => (string) __('Full Waivers'), 'value' => $fullCount, 'color' => '#4f46e5'],
                ['label' => (string) __('Half Waivers'), 'value' => $halfCount, 'color' => '#0284c7'],
                ['label' => (string) __('Review Due'), 'value' => $reviewDueCount, 'color' => '#d97706'],
            ],
            'filters' => $filters,
        ];
    }

    /**
     * @param  array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis?: list<array{label: string, value: string|int, color?: string}>,
     *     filters?: list<string>
     * }  $report
     */
    public function streamCsv(array $report, string $filenamePrefix): StreamedResponse
    {
        $filename = $filenamePrefix.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $report['headings']);

            foreach ($report['rows'] as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>
     * }  $report
     */
    public function downloadXlsx(array $report, string $filenamePrefix): BinaryFileResponse
    {
        $filename = $filenamePrefix.'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(
            new TabularReportExport($report['headings'], $report['rows'], $report['title']),
            $filename,
        );
    }

    /**
     * @param  array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis?: list<array{label: string, value: string|int, color?: string}>,
     *     filters?: list<string>
     * }  $report
     */
    public function streamPdf(array $report, int $institutionId, string $filenamePrefix): StreamedResponse
    {
        $institution = Institution::query()->find($institutionId);
        $filename = $filenamePrefix.'-'.now()->format('Ymd-His').'.pdf';

        $pdf = Pdf::loadView('pdf.tabular-report', [
            'institutionName' => $institution !== null ? $institution->name : (string) config('app.name', 'EduPortal'),
            'title' => $report['title'],
            'generatedAt' => now()->format('Y-m-d H:i'),
            'filterSummary' => implode(' | ', $report['filters'] ?? []),
            'kpis' => $report['kpis'] ?? [],
            'headings' => $report['headings'],
            'rows' => $report['rows'],
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
