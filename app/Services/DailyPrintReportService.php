<?php

declare(strict_types=1);

namespace App\Services;

use App\Exports\DailyPrintReportExport;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\PrintRecord;
use App\Models\ReprintRequest;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyPrintReportService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
    ) {}

    /**
     * Build filtered PrintRecord query for the given local date window in institution timezone (§7.7, §13).
     *
     * @return Builder<PrintRecord>
     */
    public function buildPrintRecordsQuery(
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        ?string $search = null,
    ): Builder {
        [$utcStart, $utcEnd] = $this->resolveUtcWindow($institutionId, $dateFrom, $dateTo);

        $query = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'student' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'material' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'schoolClass' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'printedBy' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'reprintRequest' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'reprintRequest.approvedBy' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
            ])
            ->where('institution_id', $institutionId)
            ->whereBetween('printed_at', [$utcStart, $utcEnd]);

        if ($classId !== null) {
            $query->where('class_id', $classId);
        }

        if ($operatorId !== null) {
            $query->where('printed_by', $operatorId);
        }

        if ($printType === 'initial') {
            $query->whereNull('reprint_request_id');
        } elseif ($printType === 'reprint') {
            $query->whereNotNull('reprint_request_id');
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function (Builder $outer) use ($term): void {
                $outer->whereHas('student', function (Builder $sq) use ($term): void {
                    $sq->withoutGlobalScope(InstitutionScope::class)
                        ->where(function (Builder $nq) use ($term): void {
                            $nq->where('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('student_code', 'like', $term);
                        });
                })
                    ->orWhereHas('material', fn (Builder $mq) => $mq->withoutGlobalScope(InstitutionScope::class)->where('title', 'like', $term))
                    ->orWhereHas('schoolClass', fn (Builder $cq) => $cq->withoutGlobalScope(InstitutionScope::class)->where('title', 'like', $term));
            });
        }

        return $query->orderByDesc('printed_at')->orderByDesc('id');
    }

    /**
     * Build filtered Spatie Activitylog audit trail query scoped strictly to printing events in the institution (§7.7).
     *
     * @return Builder<Activity>
     */
    public function buildAuditTrailQuery(
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?string $eventFilter = 'all',
        ?string $search = null,
    ): Builder {
        [$utcStart, $utcEnd] = $this->resolveUtcWindow($institutionId, $dateFrom, $dateTo);

        $printingEvents = [
            'printing.marked',
            'printing.reprint_requested',
            'printing.reprint_approved',
            'printing.reprint_rejected',
            'printing.reprint_used',
        ];

        $query = Activity::query()
            ->with([
                'causer' => fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'subject' => function (MorphTo $morphTo): void {
                    $morphTo->constrain([
                        PrintRecord::class => fn (Builder $q) => $q->withoutGlobalScope(InstitutionScope::class),
                        ReprintRequest::class => fn (Builder $q) => $q->withoutGlobalScope(InstitutionScope::class),
                    ]);
                },
            ])
            ->whereBetween('created_at', [$utcStart, $utcEnd])
            ->where(function (Builder $tenantScope) use ($institutionId): void {
                $tenantScope->where(function (Builder $sub) use ($institutionId): void {
                    $sub->where('subject_type', PrintRecord::class)
                        ->whereIn(
                            'subject_id',
                            PrintRecord::withoutGlobalScope(InstitutionScope::class)
                                ->where('institution_id', $institutionId)
                                ->select('id')
                        );
                })->orWhere(function (Builder $sub) use ($institutionId): void {
                    $sub->where('subject_type', ReprintRequest::class)
                        ->whereIn(
                            'subject_id',
                            ReprintRequest::withoutGlobalScope(InstitutionScope::class)
                                ->where('institution_id', $institutionId)
                                ->select('id')
                        );
                });
            });

        if ($eventFilter !== null && $eventFilter !== 'all' && in_array($eventFilter, $printingEvents, true)) {
            $query->where('event', $eventFilter);
        } else {
            $query->whereIn('event', $printingEvents);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function (Builder $outer) use ($term): void {
                $outer->where('description', 'like', $term)
                    ->orWhere('event', 'like', $term)
                    ->orWhereHasMorph('causer', [User::class], fn (Builder $uq) => $uq->where('name', 'like', $term));
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Compute daily/period summary KPIs and per-material & per-operator breakdowns (§7.7, §13).
     *
     * @return array{
     *     date_from: string,
     *     date_to: string,
     *     period_label: string,
     *     timezone: string,
     *     summary: array{
     *         total_transactions: int,
     *         total_copies: int,
     *         initial_copies: int,
     *         reprint_copies: int,
     *         unique_students: int,
     *         unique_materials: int
     *     },
     *     by_material: Collection<int, array{
     *         material_id: int,
     *         material_title: string,
     *         class_title: string,
     *         month_label: string,
     *         transactions: int,
     *         total_copies: int,
     *         reprint_copies: int,
     *         unique_students: int
     *     }>,
     *     by_staff: Collection<int, array{
     *         operator_id: int|null,
     *         operator_name: string,
     *         transactions: int,
     *         total_copies: int,
     *         reprint_copies: int
     *     }>
     * }
     */
    public function getDailyOverview(
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        ?string $search = null,
    ): array {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $records = $this->buildPrintRecordsQuery(
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $classId,
            operatorId: $operatorId,
            printType: $printType,
            search: $search,
        )->get();

        $totalTransactions = $records->count();
        $totalCopies = (int) $records->sum('copies');
        $initialCopies = (int) $records->whereNull('reprint_request_id')->sum('copies');
        $reprintCopies = (int) $records->whereNotNull('reprint_request_id')->sum('copies');
        $uniqueStudents = $records->pluck('student_id')->unique()->count();
        $uniqueMaterials = $records->pluck('material_id')->unique()->count();

        /** @var Collection<int, array{material_id: int, material_title: string, class_title: string, month_label: string, transactions: int, total_copies: int, reprint_copies: int, unique_students: int}> $byMaterial */
        $byMaterial = $records
            ->groupBy(fn (PrintRecord $r): string => $r->material_id.':'.$r->month->toDateString())
            ->map(function (Collection $group): array {
                /** @var PrintRecord $first */
                $first = $group->first();
                /** @var LearningMaterial|null $mat */
                $mat = $first->material;
                $schoolClass = $first->schoolClass;

                return [
                    'material_id' => $first->material_id,
                    'material_title' => $mat !== null ? $mat->title : (string) __('Material'),
                    'class_title' => $schoolClass !== null ? $schoolClass->title : (string) __('Class'),
                    'month_label' => $first->month->format('F Y'),
                    'transactions' => $group->count(),
                    'total_copies' => (int) $group->sum('copies'),
                    'reprint_copies' => (int) $group->whereNotNull('reprint_request_id')->sum('copies'),
                    'unique_students' => $group->pluck('student_id')->unique()->count(),
                ];
            })
            ->sortByDesc('total_copies')
            ->values();

        /** @var Collection<int, array{operator_id: int|null, operator_name: string, transactions: int, total_copies: int, reprint_copies: int}> $byStaff */
        $byStaff = $records
            ->groupBy(fn (PrintRecord $r): string => (string) ($r->printed_by ?? '0'))
            ->map(function (Collection $group): array {
                /** @var PrintRecord $first */
                $first = $group->first();
                $staff = $first->printedBy;

                return [
                    'operator_id' => $first->printed_by,
                    'operator_name' => $staff !== null ? $staff->name : (string) __('System / Deleted Staff'),
                    'transactions' => $group->count(),
                    'total_copies' => (int) $group->sum('copies'),
                    'reprint_copies' => (int) $group->whereNotNull('reprint_request_id')->sum('copies'),
                ];
            })
            ->sortByDesc('total_copies')
            ->values();

        [$fromCarbon, $toCarbon] = $this->parseDateStrings($dateFrom, $dateTo, $tz);
        $periodLabel = $fromCarbon->toDateString() === $toCarbon->toDateString()
            ? $fromCarbon->format('F j, Y')
            : $fromCarbon->format('M j, Y').' – '.$toCarbon->format('M j, Y');

        return [
            'date_from' => $fromCarbon->toDateString(),
            'date_to' => $toCarbon->toDateString(),
            'period_label' => $periodLabel,
            'timezone' => $tz,
            'summary' => [
                'total_transactions' => $totalTransactions,
                'total_copies' => $totalCopies,
                'initial_copies' => $initialCopies,
                'reprint_copies' => $reprintCopies,
                'unique_students' => $uniqueStudents,
                'unique_materials' => $uniqueMaterials,
            ],
            'by_material' => $byMaterial,
            'by_staff' => $byStaff,
        ];
    }

    /**
     * Prepare normalized table rows for CSV, XLSX, and PDF exports across all report views (§13).
     *
     * @return array{
     *     title: string,
     *     period_label: string,
     *     headings: array<int, string>,
     *     rows: array<int, array<int, string|int|float>>,
     *     summary: array<string, int>
     * }
     */
    public function prepareReportTable(
        string $reportMode,
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        string $auditEvent = 'all',
        ?string $search = null,
    ): array {
        $overview = $this->getDailyOverview(
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $classId,
            operatorId: $operatorId,
            printType: $printType,
            search: $search,
        );
        $tz = $overview['timezone'];

        if ($reportMode === 'by_material') {
            $headings = [
                (string) __('Material'),
                (string) __('Class'),
                (string) __('Billing Month'),
                (string) __('Transactions'),
                (string) __('Total Copies'),
                (string) __('Reprint Copies'),
                (string) __('Unique Students'),
            ];

            $rows = $overview['by_material']->map(fn (array $row): array => [
                $row['material_title'],
                $row['class_title'],
                $row['month_label'],
                $row['transactions'],
                $row['total_copies'],
                $row['reprint_copies'],
                $row['unique_students'],
            ])->all();

            return [
                'title' => (string) __('Daily Print Summary by Material'),
                'period_label' => $overview['period_label'],
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $overview['summary'],
            ];
        }

        if ($reportMode === 'audit_trail') {
            $logs = $this->buildAuditTrailQuery(
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                eventFilter: $auditEvent,
                search: $search,
            )->get();

            $headings = [
                (string) __('Timestamp'),
                (string) __('Event'),
                (string) __('Actor'),
                (string) __('Description'),
                (string) __('Subject Type'),
                (string) __('Subject ID'),
            ];

            $rows = $logs->map(function (Activity $log) use ($tz): array {
                $causer = $log->causer;
                $actorName = $causer instanceof User ? $causer->name : (string) __('System');

                return [
                    $log->created_at !== null ? $log->created_at->copy()->setTimezone($tz)->format('Y-m-d H:i:s') : '—',
                    (string) ($log->event ?? '—'),
                    $actorName,
                    (string) $log->description,
                    class_basename((string) $log->subject_type),
                    (string) ($log->subject_id ?? '—'),
                ];
            })->all();

            return [
                'title' => (string) __('Printing Counter Audit Trail'),
                'period_label' => $overview['period_label'],
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $overview['summary'],
            ];
        }

        $records = $this->buildPrintRecordsQuery(
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $classId,
            operatorId: $operatorId,
            printType: $printType,
            search: $search,
        )->get();

        $headings = [
            (string) __('Printed At'),
            (string) __('Student Code'),
            (string) __('Student Name'),
            (string) __('Class'),
            (string) __('Material'),
            (string) __('Billing Month'),
            (string) __('Copies'),
            (string) __('Type'),
            (string) __('Printed By'),
            (string) __('Approved By'),
        ];

        $rows = $records->map(function (PrintRecord $r) use ($tz): array {
            $reprintApprovedBy = $r->reprintRequest !== null
                ? ($r->reprintRequest->approvedBy->name ?? '—')
                : '—';

            return [
                $r->printed_at->copy()->setTimezone($tz)->format('Y-m-d H:i:s'),
                $r->student->student_code ?? '—',
                $r->student->full_name ?? '—',
                $r->schoolClass->title ?? '—',
                $r->material->title ?? '—',
                $r->month->format('F Y'),
                $r->copies,
                $r->reprint_request_id !== null ? (string) __('Approved Reprint') : (string) __('Standard Print'),
                $r->printedBy->name ?? '—',
                $reprintApprovedBy,
            ];
        })->all();

        return [
            'title' => (string) __('Daily Print Activity Log'),
            'period_label' => $overview['period_label'],
            'headings' => $headings,
            'rows' => $rows,
            'summary' => $overview['summary'],
        ];
    }

    public function exportCsv(
        string $reportMode,
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        string $auditEvent = 'all',
        ?string $search = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $dateFrom, $dateTo, $classId, $operatorId, $printType, $auditEvent, $search);
        $filename = 'print-report-'.$reportMode.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($table): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $table['headings']);
            foreach ($table['rows'] as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportXlsx(
        string $reportMode,
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        string $auditEvent = 'all',
        ?string $search = null,
    ): BinaryFileResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $dateFrom, $dateTo, $classId, $operatorId, $printType, $auditEvent, $search);
        $filename = 'print-report-'.$reportMode.'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(
            new DailyPrintReportExport($table['headings'], $table['rows'], $table['title']),
            $filename
        );
    }

    public function exportPdf(
        string $reportMode,
        int $institutionId,
        string $dateFrom,
        string $dateTo,
        ?int $classId = null,
        ?int $operatorId = null,
        string $printType = 'all',
        string $auditEvent = 'all',
        ?string $search = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $dateFrom, $dateTo, $classId, $operatorId, $printType, $auditEvent, $search);
        $institution = Institution::find($institutionId);
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);

        $pdf = Pdf::loadView('pdf.daily-print-report', [
            'institutionName' => $institution !== null ? $institution->name : config('app.name', 'EduPortal'),
            'title' => $table['title'],
            'periodLabel' => $table['period_label'],
            'headings' => $table['headings'],
            'rows' => $table['rows'],
            'summary' => $table['summary'],
            'generatedAt' => Carbon::now($tz)->format('Y-m-d H:i T'),
        ])->setPaper('a4', 'landscape');

        $filename = 'print-report-'.$reportMode.'-'.now()->format('Ymd-His').'.pdf';

        return response()->streamDownload(static function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveUtcWindow(int $institutionId, string $dateFrom, string $dateTo): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        [$fromCarbon, $toCarbon] = $this->parseDateStrings($dateFrom, $dateTo, $tz);

        return [
            $fromCarbon->copy()->startOfDay()->utc(),
            $toCarbon->copy()->endOfDay()->utc(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function parseDateStrings(string $dateFrom, string $dateTo, string $tz): array
    {
        try {
            $from = Carbon::parse($dateFrom !== '' ? $dateFrom : Carbon::now($tz)->toDateString(), $tz)->startOfDay();
        } catch (\Throwable) {
            $from = Carbon::now($tz)->startOfDay();
        }

        try {
            $to = Carbon::parse($dateTo !== '' ? $dateTo : $from->toDateString(), $tz)->startOfDay();
        } catch (\Throwable) {
            $to = $from->copy();
        }

        if ($to->lessThan($from)) {
            $to = $from->copy();
        }

        return [$from, $to];
    }
}
