<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\DailyPrintReportService;
use App\Services\FeeCalculationService;
use App\Services\MonthlyCollectionReportService;
use App\Services\PortalReportsService;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class ReportsHub extends Component
{
    public const REPORT_KEYS = [
        'assignments',
        'quizzes',
        'free_cards',
        'attendance',
        'fees',
        'printing',
    ];

    #[Url]
    public string $activeReport = 'assignments';

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $classId = null;

    #[Url]
    public string $fromDate = '';

    #[Url]
    public string $toDate = '';

    // Assignment completion filters
    public ?int $assignmentId = null;

    public string $assignmentStatus = 'all';

    public string $assignmentFromDate = '';

    public string $assignmentToDate = '';

    // Quiz analytics filters
    public string $quizMode = 'overview';

    public ?int $quizId = null;

    // Free-card list filters
    public string $freeCardStatus = 'active';

    public string $freeCardType = 'all';

    public bool $onlyReviewDue = false;

    // Attendance quick-export filters
    public string $attendanceMode = 'class';

    public string $attendanceStatus = 'all';

    // Monthly fee collection / unpaid quick-export filters
    public string $feeMode = 'class_summary';

    public string $feeMonth = '';

    // Daily print activity quick-export filters
    public string $printMode = 'records';

    public string $printType = 'all';

    public function mount(FeeCalculationService $feeService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->can('reports.view')) {
            abort(403, __('You do not have permission to access portal reports.'));
        }

        if (! in_array($this->activeReport, self::REPORT_KEYS, true)) {
            $this->activeReport = 'assignments';
        }

        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $now = Carbon::now($tz);

        if ($this->fromDate === '') {
            $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        }
        if ($this->toDate === '') {
            $this->toDate = $now->toDateString();
        }
        if ($this->feeMonth === '') {
            $this->feeMonth = $now->format('Y-m');
        }
    }

    public function setActiveReport(string $report): void
    {
        if (in_array($report, self::REPORT_KEYS, true)) {
            $this->activeReport = $report;
        }
    }

    public function updatedClassId(): void
    {
        if ((int) $this->classId === 0) {
            $this->classId = null;
        }
        $this->assignmentId = null;
        $this->quizId = null;
    }

    public function updatedAssignmentId(): void
    {
        if ((int) $this->assignmentId === 0) {
            $this->assignmentId = null;
        }
    }

    public function updatedQuizId(): void
    {
        if ((int) $this->quizId === 0) {
            $this->quizId = null;
        }
    }

    public function resetFilters(FeeCalculationService $feeService): void
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $now = Carbon::now($tz);

        $this->search = '';
        $this->classId = null;
        $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        $this->toDate = $now->toDateString();
        $this->assignmentId = null;
        $this->assignmentStatus = 'all';
        $this->assignmentFromDate = '';
        $this->assignmentToDate = '';
        $this->quizMode = 'overview';
        $this->quizId = null;
        $this->freeCardStatus = 'active';
        $this->freeCardType = 'all';
        $this->onlyReviewDue = false;
        $this->attendanceMode = 'class';
        $this->attendanceStatus = 'all';
        $this->feeMode = 'class_summary';
        $this->feeMonth = $now->format('Y-m');
        $this->printMode = 'records';
        $this->printType = 'all';
    }

    public function exportCsv(
        PortalReportsService $portalReports,
        AttendanceReportService $attendanceReports,
        MonthlyCollectionReportService $feeReports,
        DailyPrintReportService $printReports,
        FeeCalculationService $feeService,
    ): StreamedResponse {
        $institutionId = $this->resolveInstitutionId();
        $cleanSearch = $this->cleanSearch();

        if ($this->activeReport === 'attendance') {
            return $attendanceReports->exportCsv(
                reportMode: $this->attendanceMode,
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                studentId: null,
                status: $this->attendanceStatus,
                search: $cleanSearch,
                teacherId: null,
            );
        }

        if ($this->activeReport === 'fees') {
            return $feeReports->exportCsv(
                reportMode: $this->feeMode,
                institutionId: $institutionId,
                month: $this->resolveNormalizedMonth($institutionId, $feeService),
                classId: $this->classId,
                search: $cleanSearch,
            );
        }

        if ($this->activeReport === 'printing') {
            [$dateFrom, $dateTo] = $this->resolvePrintDates($institutionId, $feeService);

            return $printReports->exportCsv(
                reportMode: $this->printMode,
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                classId: $this->classId,
                operatorId: null,
                printType: $this->printType,
                auditEvent: 'all',
                search: $cleanSearch,
            );
        }

        [$report, $prefix] = $this->buildPortalReport($portalReports, $institutionId);

        return $portalReports->streamCsv($report, $prefix);
    }

    public function exportXlsx(
        PortalReportsService $portalReports,
        AttendanceReportService $attendanceReports,
        MonthlyCollectionReportService $feeReports,
        DailyPrintReportService $printReports,
        FeeCalculationService $feeService,
    ): BinaryFileResponse {
        $institutionId = $this->resolveInstitutionId();
        $cleanSearch = $this->cleanSearch();

        if ($this->activeReport === 'attendance') {
            return $attendanceReports->exportXlsx(
                reportMode: $this->attendanceMode,
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                studentId: null,
                status: $this->attendanceStatus,
                search: $cleanSearch,
                teacherId: null,
            );
        }

        if ($this->activeReport === 'fees') {
            return $feeReports->exportXlsx(
                reportMode: $this->feeMode,
                institutionId: $institutionId,
                month: $this->resolveNormalizedMonth($institutionId, $feeService),
                classId: $this->classId,
                search: $cleanSearch,
            );
        }

        if ($this->activeReport === 'printing') {
            [$dateFrom, $dateTo] = $this->resolvePrintDates($institutionId, $feeService);

            return $printReports->exportXlsx(
                reportMode: $this->printMode,
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                classId: $this->classId,
                operatorId: null,
                printType: $this->printType,
                auditEvent: 'all',
                search: $cleanSearch,
            );
        }

        [$report, $prefix] = $this->buildPortalReport($portalReports, $institutionId);

        return $portalReports->downloadXlsx($report, $prefix);
    }

    public function exportPdf(
        PortalReportsService $portalReports,
        AttendanceReportService $attendanceReports,
        MonthlyCollectionReportService $feeReports,
        DailyPrintReportService $printReports,
        FeeCalculationService $feeService,
    ): StreamedResponse {
        $institutionId = $this->resolveInstitutionId();
        $cleanSearch = $this->cleanSearch();

        if ($this->activeReport === 'attendance') {
            return $attendanceReports->exportPdf(
                reportMode: $this->attendanceMode,
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                studentId: null,
                status: $this->attendanceStatus,
                search: $cleanSearch,
                teacherId: null,
            );
        }

        if ($this->activeReport === 'fees') {
            return $feeReports->exportPdf(
                reportMode: $this->feeMode,
                institutionId: $institutionId,
                month: $this->resolveNormalizedMonth($institutionId, $feeService),
                classId: $this->classId,
                search: $cleanSearch,
            );
        }

        if ($this->activeReport === 'printing') {
            [$dateFrom, $dateTo] = $this->resolvePrintDates($institutionId, $feeService);

            return $printReports->exportPdf(
                reportMode: $this->printMode,
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                classId: $this->classId,
                operatorId: null,
                printType: $this->printType,
                auditEvent: 'all',
                search: $cleanSearch,
            );
        }

        [$report, $prefix] = $this->buildPortalReport($portalReports, $institutionId);

        return $portalReports->streamPdf($report, $institutionId, $prefix);
    }

    public function render(PortalReportsService $portalReports): View
    {
        $institutionId = $this->resolveInstitutionId();

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('title')
            ->get();

        $assignments = Assignment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->when($this->classId !== null, fn ($q) => $q->where('class_id', $this->classId))
            ->orderByDesc('deadline')
            ->get(['id', 'title', 'class_id']);

        $quizzes = Quiz::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->when($this->classId !== null, fn ($q) => $q->where('class_id', $this->classId))
            ->orderByDesc('id')
            ->get(['id', 'title', 'class_id']);

        $reportData = null;
        if (in_array($this->activeReport, ['assignments', 'quizzes', 'free_cards'], true)) {
            [$reportData] = $this->buildPortalReport($portalReports, $institutionId);
        }

        return view('livewire.admin.reports-hub', [
            'classes' => $classes,
            'assignments' => $assignments,
            'quizzes' => $quizzes,
            'reportData' => $reportData,
        ]);
    }

    /**
     * @return array{
     *     0: array{
     *         title: string,
     *         headings: list<string>,
     *         rows: list<list<string|int|float>>,
     *         kpis: list<array{label: string, value: string|int, color?: string}>,
     *         filters: list<string>
     *     },
     *     1: string
     * }
     */
    private function buildPortalReport(PortalReportsService $portalReports, int $institutionId): array
    {
        $cleanSearch = $this->cleanSearch();

        return match ($this->activeReport) {
            'quizzes' => [
                $portalReports->buildQuizReport(
                    institutionId: $institutionId,
                    mode: $this->quizMode,
                    classId: $this->classId,
                    quizId: $this->quizId,
                    search: $cleanSearch,
                ),
                'quiz-report-'.$this->quizMode,
            ],
            'free_cards' => [
                $portalReports->buildFreeCardReport(
                    institutionId: $institutionId,
                    status: $this->freeCardStatus,
                    type: $this->freeCardType,
                    classId: $this->classId,
                    onlyReviewDue: $this->onlyReviewDue,
                    search: $cleanSearch,
                ),
                'free-cards-report',
            ],
            default => [
                $portalReports->buildAssignmentCompletionReport(
                    institutionId: $institutionId,
                    classId: $this->classId,
                    assignmentId: $this->assignmentId,
                    statusFilter: $this->assignmentStatus,
                    fromDate: $this->assignmentFromDate !== '' ? $this->assignmentFromDate : null,
                    toDate: $this->assignmentToDate !== '' ? $this->assignmentToDate : null,
                    search: $cleanSearch,
                ),
                'assignment-completion-report',
            ],
        };
    }

    private function cleanSearch(): ?string
    {
        $trimmed = trim($this->search);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolveInstitutionId(): int
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && $user->institution_id !== null) {
            return (int) $user->institution_id;
        }

        return (int) (current_institution_id() ?? 1);
    }

    private function resolveTimezone(int $institutionId, FeeCalculationService $feeService): string
    {
        $inst = Institution::find($institutionId);

        return ($inst !== null && ! empty($inst->timezone))
            ? (string) $inst->timezone
            : $feeService->resolveInstitutionTimezone($institutionId);
    }

    private function resolveNormalizedMonth(int $institutionId, FeeCalculationService $feeService): Carbon
    {
        $tz = $this->resolveTimezone($institutionId, $feeService);

        try {
            $parsed = $feeService->normalizeMonth($this->feeMonth !== '' ? $this->feeMonth : Carbon::now($tz), $tz);
            $this->feeMonth = $parsed->format('Y-m');

            return $parsed;
        } catch (InvalidArgumentException) {
            $fallback = $feeService->normalizeMonth(Carbon::now($tz), $tz);
            $this->feeMonth = $fallback->format('Y-m');

            return $fallback;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvePrintDates(int $institutionId, FeeCalculationService $feeService): array
    {
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $today = Carbon::now($tz)->toDateString();

        $from = $this->fromDate !== '' ? $this->fromDate : $today;
        $to = $this->toDate !== '' ? $this->toDate : $today;

        return [$from, $to];
    }
}
