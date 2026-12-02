<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\StudentStatus;
use App\Exports\MonthlyCollectionReportExport;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\Scopes\InstitutionScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyCollectionReportService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
        private FeeReminderService $feeReminderService,
    ) {}

    /**
     * Build complete monthly financial telemetry and class breakdown across an institution (§13).
     *
     * @return array{
     *     month_key: string,
     *     month_label: string,
     *     summary: array{
     *         expected_net_total: float,
     *         collected_total: float,
     *         pending_total: float,
     *         outstanding_total: float,
     *         discount_total: float,
     *         collection_rate: float,
     *         paid_count: int,
     *         pending_count: int,
     *         unpaid_count: int,
     *         rejected_count: int,
     *         exempt_count: int
     *     },
     *     classes: Collection<int, array<string, mixed>>
     * }
     */
    public function getMonthlyOverview(
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
    ): array {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->feeCalculationService->normalizeMonth($month, $tz);
        $monthKey = $monthStart->toDateString();
        $monthLabel = $monthStart->format('F Y');

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->with('teacher')
            ->where('institution_id', $institutionId)
            ->when($classId !== null, fn (Builder $q) => $q->where('id', $classId))
            ->when($search !== null && trim($search) !== '' && $classId === null, function (Builder $q) use ($search): void {
                // Keep classes matching search directly or containing matching students
                $term = '%'.trim($search).'%';
                $q->where(function (Builder $sub) use ($term, $search): void {
                    $sub->where('title', 'like', $term)
                        ->orWhere('subject', 'like', $term)
                        ->orWhereHas('enrollments.student', function (Builder $sq) use ($search): void {
                            $this->applyStudentTokenSearch($sq->withoutGlobalScope(InstitutionScope::class), $search);
                        });
                });
            })
            ->orderBy('title')
            ->get();

        $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student', 'schoolClass'])
            ->where('institution_id', $institutionId)
            ->where('status', EnrollmentStatus::Active->value)
            ->when($classId !== null, fn (Builder $q) => $q->where('class_id', $classId))
            ->whereHas('student', function (Builder $sq) use ($search): void {
                $sq->withoutGlobalScope(InstitutionScope::class)
                    ->whereNull('deleted_at')
                    ->whereIn('status', [StudentStatus::Active->value, StudentStatus::Registered->value]);

                if ($search !== null && trim($search) !== '') {
                    $this->applyStudentTokenSearch($sq, $search);
                }
            })
            ->get();

        $payments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student', 'schoolClass'])
            ->where('institution_id', $institutionId)
            ->whereDate('month', $monthKey)
            ->when($classId !== null, fn (Builder $q) => $q->where('class_id', $classId))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $clean = trim($search);
                $refTerm = '%'.mb_strtoupper((string) preg_replace('/\s+/', '', $clean)).'%';
                $q->where(function (Builder $outer) use ($clean, $refTerm): void {
                    $outer->where('reference_no', 'like', $refTerm)
                        ->orWhereHas('student', fn (Builder $sq) => $this->applyStudentTokenSearch($sq->withoutGlobalScope(InstitutionScope::class), $clean));
                });
            })
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        /** @var array<string, Payment> $latestPaymentBySlot */
        $latestPaymentBySlot = [];
        foreach ($payments as $payment) {
            $slotKey = "{$payment->student_id}:{$payment->class_id}";
            if (! isset($latestPaymentBySlot[$slotKey])) {
                $latestPaymentBySlot[$slotKey] = $payment;
            }
        }

        /** @var array<int, array<string, mixed>> $classBuckets */
        $classBuckets = [];
        foreach ($classes as $schoolClass) {
            $teacher = $schoolClass->teacher;
            $classBuckets[$schoolClass->id] = [
                'class_id' => $schoolClass->id,
                'class_title' => $schoolClass->title,
                'subject' => $schoolClass->subject ?? '—',
                'teacher_name' => $teacher !== null ? $teacher->name : (string) __('Unassigned'),
                'fee_amount' => round((float) $schoolClass->fee_amount, 2),
                'billable_students' => 0,
                'exempt_students' => 0,
                'paid_count' => 0,
                'pending_count' => 0,
                'unpaid_count' => 0,
                'rejected_count' => 0,
                'expected_total' => 0.0,
                'discount_total' => 0.0,
                'collected_total' => 0.0,
                'pending_total' => 0.0,
                'outstanding_total' => 0.0,
                'collection_rate' => 0.0,
            ];
        }

        $countedPaymentIds = [];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            $schoolClass = $enrollment->schoolClass;
            if ($student === null || $schoolClass === null || ! isset($classBuckets[$schoolClass->id])) {
                continue;
            }

            $calc = $this->feeCalculationService->calculateClassFee($student, $schoolClass, $monthStart);
            $slotKey = "{$student->id}:{$schoolClass->id}";
            $latestPayment = $latestPaymentBySlot[$slotKey] ?? null;

            if ($calc['is_exempt']) {
                $classBuckets[$schoolClass->id]['exempt_students']++;
                if ($calc['discount_total'] > 0) {
                    $classBuckets[$schoolClass->id]['discount_total'] = round(
                        $classBuckets[$schoolClass->id]['discount_total'] + $calc['discount_total'],
                        2
                    );
                }

                continue;
            }

            $classBuckets[$schoolClass->id]['billable_students']++;

            if ($latestPayment !== null && $latestPayment->status === PaymentStatus::Paid) {
                $countedPaymentIds[$latestPayment->id] = true;
                $paidAmt = round((float) $latestPayment->amount, 2);
                $discAmt = round((float) $latestPayment->discount_amount, 2);
                $classBuckets[$schoolClass->id]['paid_count']++;
                $classBuckets[$schoolClass->id]['collected_total'] = round($classBuckets[$schoolClass->id]['collected_total'] + $paidAmt, 2);
                $classBuckets[$schoolClass->id]['expected_total'] = round($classBuckets[$schoolClass->id]['expected_total'] + $paidAmt, 2);
                $classBuckets[$schoolClass->id]['discount_total'] = round($classBuckets[$schoolClass->id]['discount_total'] + $discAmt, 2);
            } elseif ($latestPayment !== null && $latestPayment->status === PaymentStatus::Pending) {
                $countedPaymentIds[$latestPayment->id] = true;
                $pendAmt = round((float) $latestPayment->amount, 2);
                $discAmt = round((float) $latestPayment->discount_amount, 2);
                $classBuckets[$schoolClass->id]['pending_count']++;
                $classBuckets[$schoolClass->id]['pending_total'] = round($classBuckets[$schoolClass->id]['pending_total'] + $pendAmt, 2);
                $classBuckets[$schoolClass->id]['expected_total'] = round($classBuckets[$schoolClass->id]['expected_total'] + $pendAmt, 2);
                $classBuckets[$schoolClass->id]['discount_total'] = round($classBuckets[$schoolClass->id]['discount_total'] + $discAmt, 2);
            } elseif ($latestPayment !== null && $latestPayment->status === PaymentStatus::Rejected) {
                $classBuckets[$schoolClass->id]['rejected_count']++;
                $classBuckets[$schoolClass->id]['outstanding_total'] = round($classBuckets[$schoolClass->id]['outstanding_total'] + $calc['net_amount'], 2);
                $classBuckets[$schoolClass->id]['expected_total'] = round($classBuckets[$schoolClass->id]['expected_total'] + $calc['net_amount'], 2);
                $classBuckets[$schoolClass->id]['discount_total'] = round($classBuckets[$schoolClass->id]['discount_total'] + $calc['discount_total'], 2);
            } else {
                $classBuckets[$schoolClass->id]['unpaid_count']++;
                $classBuckets[$schoolClass->id]['outstanding_total'] = round($classBuckets[$schoolClass->id]['outstanding_total'] + $calc['net_amount'], 2);
                $classBuckets[$schoolClass->id]['expected_total'] = round($classBuckets[$schoolClass->id]['expected_total'] + $calc['net_amount'], 2);
                $classBuckets[$schoolClass->id]['discount_total'] = round($classBuckets[$schoolClass->id]['discount_total'] + $calc['discount_total'], 2);
            }
        }

        // Also include approved payments from students who may have later dropped/left so historical collections stay exact
        foreach ($payments as $payment) {
            if ($payment->status !== PaymentStatus::Paid || isset($countedPaymentIds[$payment->id])) {
                continue;
            }
            if (! isset($classBuckets[$payment->class_id])) {
                continue;
            }

            $paidAmt = round((float) $payment->amount, 2);
            $discAmt = round((float) $payment->discount_amount, 2);
            $classBuckets[$payment->class_id]['billable_students']++;
            $classBuckets[$payment->class_id]['paid_count']++;
            $classBuckets[$payment->class_id]['collected_total'] = round($classBuckets[$payment->class_id]['collected_total'] + $paidAmt, 2);
            $classBuckets[$payment->class_id]['expected_total'] = round($classBuckets[$payment->class_id]['expected_total'] + $paidAmt, 2);
            $classBuckets[$payment->class_id]['discount_total'] = round($classBuckets[$payment->class_id]['discount_total'] + $discAmt, 2);
        }

        $expectedNetTotal = 0.0;
        $collectedTotal = 0.0;
        $pendingTotal = 0.0;
        $outstandingTotal = 0.0;
        $discountTotal = 0.0;
        $paidCount = 0;
        $pendingCount = 0;
        $unpaidCount = 0;
        $rejectedCount = 0;
        $exemptCount = 0;

        foreach ($classBuckets as $cid => $bucket) {
            $exp = (float) $bucket['expected_total'];
            $col = (float) $bucket['collected_total'];
            $classBuckets[$cid]['collection_rate'] = $exp > 0 ? round(($col / $exp) * 100, 1) : 0.0;

            $expectedNetTotal = round($expectedNetTotal + $exp, 2);
            $collectedTotal = round($collectedTotal + $col, 2);
            $pendingTotal = round($pendingTotal + (float) $bucket['pending_total'], 2);
            $outstandingTotal = round($outstandingTotal + (float) $bucket['outstanding_total'], 2);
            $discountTotal = round($discountTotal + (float) $bucket['discount_total'], 2);

            $paidCount += (int) $bucket['paid_count'];
            $pendingCount += (int) $bucket['pending_count'];
            $unpaidCount += (int) $bucket['unpaid_count'];
            $rejectedCount += (int) $bucket['rejected_count'];
            $exemptCount += (int) $bucket['exempt_students'];
        }

        $overallRate = $expectedNetTotal > 0 ? round(($collectedTotal / $expectedNetTotal) * 100, 1) : 0.0;

        /** @var Collection<int, array<string, mixed>> $classesCollection */
        $classesCollection = collect(array_values($classBuckets));

        return [
            'month_key' => $monthKey,
            'month_label' => $monthLabel,
            'summary' => [
                'expected_net_total' => $expectedNetTotal,
                'collected_total' => $collectedTotal,
                'pending_total' => $pendingTotal,
                'outstanding_total' => $outstandingTotal,
                'discount_total' => $discountTotal,
                'collection_rate' => $overallRate,
                'paid_count' => $paidCount,
                'pending_count' => $pendingCount,
                'unpaid_count' => $unpaidCount,
                'rejected_count' => $rejectedCount,
                'exempt_count' => $exemptCount,
            ],
            'classes' => $classesCollection,
        ];
    }

    /**
     * Build query of verified (or filtered) payments for a specific month (§13).
     *
     * @return Builder<Payment>
     */
    public function buildCollectionsQuery(
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
        string $status = 'approved',
    ): Builder {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->feeCalculationService->normalizeMonth($month, $tz);

        return Payment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student', 'schoolClass', 'receipt', 'reviewedBy'])
            ->where('institution_id', $institutionId)
            ->whereDate('month', $monthStart->toDateString())
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_id', $classId))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $clean = trim($search);
                $refTerm = '%'.mb_strtoupper((string) preg_replace('/\s+/', '', $clean)).'%';
                $q->where(function (Builder $outer) use ($clean, $refTerm): void {
                    $outer->where('reference_no', 'like', $refTerm)
                        ->orWhereHas('receipt', fn (Builder $rq) => $rq->withoutGlobalScope(InstitutionScope::class)->where('number', 'like', $refTerm))
                        ->orWhereHas('student', fn (Builder $sq) => $this->applyStudentTokenSearch($sq->withoutGlobalScope(InstitutionScope::class), $clean));
                });
            })
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id');
    }

    /**
     * Prepare normalized headings, rows, and KPIs for CSV, XLSX, and PDF exports.
     *
     * @return array{
     *     title: string,
     *     period_label: string,
     *     headings: array<int, string>,
     *     rows: array<int, array<int, string|int|float>>,
     *     summary: array<string, int|float>
     * }
     */
    public function prepareReportTable(
        string $reportMode,
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
    ): array {
        $overview = $this->getMonthlyOverview($institutionId, $month, $classId, $search);

        if ($reportMode === 'collections') {
            $payments = $this->buildCollectionsQuery($institutionId, $month, $classId, $search, 'approved')->get();
            $headings = [
                (string) __('Receipt No'),
                (string) __('Student Code'),
                (string) __('Student Name'),
                (string) __('Class'),
                (string) __('Base Fee'),
                (string) __('Discount'),
                (string) __('Collected Amount'),
                (string) __('Reference No'),
                (string) __('Verified By'),
                (string) __('Verified At'),
            ];

            $rows = $payments->map(function (Payment $p): array {
                $student = $p->student;
                $schoolClass = $p->schoolClass;
                $receipt = $p->receipt;
                $reviewer = $p->reviewedBy;

                return [
                    $receipt !== null ? $receipt->number : '—',
                    $student !== null ? $student->student_code : '—',
                    $student !== null ? $student->full_name : '—',
                    $schoolClass !== null ? $schoolClass->title : '—',
                    number_format((float) $p->base_amount, 2, '.', ''),
                    number_format((float) $p->discount_amount, 2, '.', ''),
                    number_format((float) $p->amount, 2, '.', ''),
                    $p->reference_no ?? '—',
                    $reviewer !== null ? $reviewer->name : '—',
                    $p->reviewed_at !== null ? $p->reviewed_at->format('Y-m-d H:i') : '—',
                ];
            })->all();

            return [
                'title' => (string) __('Monthly Verified Fee Collections Ledger'),
                'period_label' => $overview['month_label'],
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $overview['summary'],
            ];
        }

        if ($reportMode === 'unpaid') {
            $unpaidReport = $this->feeReminderService->getUnpaidSlots(
                institutionId: $institutionId,
                month: $overview['month_key'],
                classId: $classId,
                search: $search,
                statusFilter: 'all_due',
            );

            $headings = [
                (string) __('Student Code'),
                (string) __('Student Name'),
                (string) __('Class'),
                (string) __('Base Fee'),
                (string) __('Concessions'),
                (string) __('Net Due'),
                (string) __('Status'),
                (string) __('Grace Deadline'),
                (string) __('Notes / Reject Reason'),
            ];

            $rows = $unpaidReport['slots']->map(function (array $slot): array {
                /** @var Student $student */
                $student = $slot['student'];
                /** @var SchoolClass $schoolClass */
                $schoolClass = $slot['school_class'];
                /** @var PaymentStatus $status */
                $status = $slot['status'];
                $calc = $slot['calculation'];
                /** @var Payment|null $latest */
                $latest = $slot['latest_payment'];

                return [
                    $student->student_code,
                    $student->full_name,
                    $schoolClass->title,
                    number_format((float) $calc['base_fee'], 2, '.', ''),
                    number_format((float) $calc['discount_total'], 2, '.', ''),
                    number_format((float) $calc['net_amount'], 2, '.', ''),
                    $status->label(),
                    $calc['grace_ends_on']->format('Y-m-d'),
                    $status === PaymentStatus::Rejected && $latest !== null ? ($latest->reject_reason ?? '—') : '—',
                ];
            })->all();

            return [
                'title' => (string) __('Monthly Unpaid Students Report'),
                'period_label' => $overview['month_label'],
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $overview['summary'],
            ];
        }

        $headings = [
            (string) __('Class'),
            (string) __('Subject'),
            (string) __('Teacher'),
            (string) __('Fee Rate'),
            (string) __('Billable'),
            (string) __('Paid'),
            (string) __('Pending'),
            (string) __('Unpaid / Rej'),
            (string) __('Exempt'),
            (string) __('Expected Net'),
            (string) __('Collected'),
            (string) __('Outstanding'),
            (string) __('Recovery %'),
        ];

        $rows = $overview['classes']->map(fn (array $row): array => [
            (string) $row['class_title'],
            (string) $row['subject'],
            (string) $row['teacher_name'],
            number_format((float) $row['fee_amount'], 2, '.', ''),
            (int) $row['billable_students'],
            (int) $row['paid_count'],
            (int) $row['pending_count'],
            (int) $row['unpaid_count'] + (int) $row['rejected_count'],
            (int) $row['exempt_students'],
            number_format((float) $row['expected_total'], 2, '.', ''),
            number_format((float) $row['collected_total'], 2, '.', ''),
            number_format((float) $row['outstanding_total'], 2, '.', ''),
            number_format((float) $row['collection_rate'], 1).'%',
        ])->all();

        return [
            'title' => (string) __('Monthly Fee Collection Summary Report'),
            'period_label' => $overview['month_label'],
            'headings' => $headings,
            'rows' => $rows,
            'summary' => $overview['summary'],
        ];
    }

    public function exportCsv(
        string $reportMode,
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $month, $classId, $search);
        $filename = 'fee-collection-'.$reportMode.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($table): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $table['headings']);
            foreach ($table['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportXlsx(
        string $reportMode,
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
    ): BinaryFileResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $month, $classId, $search);
        $filename = 'fee-collection-'.$reportMode.'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(
            new MonthlyCollectionReportExport($table['headings'], $table['rows'], $table['title']),
            $filename
        );
    }

    public function exportPdf(
        string $reportMode,
        int $institutionId,
        CarbonInterface|string $month,
        ?int $classId = null,
        ?string $search = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable($reportMode, $institutionId, $month, $classId, $search);
        $institution = Institution::find($institutionId);

        $filters = [];
        if ($classId !== null) {
            $className = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('id', $classId)
                ->value('title');
            if (is_string($className) && $className !== '') {
                $filters[] = __('Class: :class', ['class' => $className]);
            }
        }
        if ($search !== null && trim($search) !== '') {
            $filters[] = __('Search: :term', ['term' => trim($search)]);
        }

        $pdf = Pdf::loadView('pdf.monthly-collection-report', [
            'institutionName' => $institution !== null ? $institution->name : (string) __('Learning Management System'),
            'title' => $table['title'],
            'generatedAt' => now()->format('Y-m-d H:i'),
            'periodLabel' => $table['period_label'],
            'filterSummary' => implode(' | ', $filters),
            'headings' => $table['headings'],
            'rows' => $table['rows'],
            'summary' => $table['summary'],
        ])->setPaper('a4', 'landscape');

        $filename = 'fee-collection-'.$reportMode.'-'.now()->format('Ymd-His').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @param  Builder<Student>  $query
     */
    private function applyStudentTokenSearch(Builder $query, string $search): void
    {
        $tokens = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || empty($tokens)) {
            return;
        }

        foreach ($tokens as $token) {
            $term = '%'.$token.'%';
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('student_code', 'like', $term);
            });
        }
    }
}
