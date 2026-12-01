<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Exports\AttendanceReportExport;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ParentAbsenceNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportService
{
    public function __construct(
        private NotificationService $notificationService,
    ) {}

    /**
     * Build attendance summary grouped by class for a given date window.
     *
     * @return Collection<int, array{
     *     class_id: int,
     *     class_title: string,
     *     subject: string,
     *     teacher_name: string,
     *     sessions_count: int,
     *     enrolled_count: int,
     *     present_count: int,
     *     late_count: int,
     *     absent_count: int,
     *     excused_count: int,
     *     total_records: int,
     *     attendance_rate: float
     * }>
     */
    public function getClassSummaryReport(
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $teacherId = null,
        ?string $search = null,
    ): Collection {
        $classes = SchoolClass::query()
            ->with('teacher')
            ->withCount([
                'enrollments as enrolled_count' => fn (Builder $q) => $q->where('status', EnrollmentStatus::Active->value),
            ])
            ->where('institution_id', $institutionId)
            ->when($classId !== null, fn (Builder $q) => $q->where('id', $classId))
            ->when($teacherId !== null, fn (Builder $q) => $q->where('teacher_id', $teacherId))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $term = '%'.trim($search).'%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('title', 'like', $term)
                        ->orWhere('subject', 'like', $term);
                });
            })
            ->orderBy('title')
            ->get();

        if ($classes->isEmpty()) {
            return collect();
        }

        $classIds = $classes->pluck('id')->all();

        $sessionCounts = ClassSession::query()
            ->where('institution_id', $institutionId)
            ->whereIn('class_id', $classIds)
            ->where('status', '!=', 'cancelled')
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('date', '<=', $toDate))
            ->selectRaw('class_id, COUNT(*) as sessions_count')
            ->groupBy('class_id')
            ->pluck('sessions_count', 'class_id');

        $statusRows = AttendanceRecord::query()
            ->join('class_sessions', 'attendance_records.session_id', '=', 'class_sessions.id')
            ->where('attendance_records.institution_id', $institutionId)
            ->whereIn('class_sessions.class_id', $classIds)
            ->where('class_sessions.status', '!=', 'cancelled')
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '<=', $toDate))
            ->selectRaw('class_sessions.class_id as class_id, attendance_records.status as status, COUNT(*) as agg')
            ->groupBy('class_sessions.class_id', 'attendance_records.status')
            ->get();

        /** @var array<int, array<string, int>> $countsByClass */
        $countsByClass = [];
        foreach ($statusRows as $row) {
            $cid = (int) $row->getAttribute('class_id');
            $rawStatus = $row->getAttribute('status');
            $statusKey = $rawStatus instanceof AttendanceStatus ? $rawStatus->value : (string) $rawStatus;
            $countsByClass[$cid][$statusKey] = (int) $row->getAttribute('agg');
        }

        return $classes->map(function (SchoolClass $schoolClass) use ($sessionCounts, $countsByClass): array {
            $counts = $countsByClass[$schoolClass->id] ?? [];
            $present = $counts[AttendanceStatus::Present->value] ?? 0;
            $late = $counts[AttendanceStatus::Late->value] ?? 0;
            $absent = $counts[AttendanceStatus::Absent->value] ?? 0;
            $excused = $counts[AttendanceStatus::Excused->value] ?? 0;
            $total = $present + $late + $absent + $excused;
            $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0;

            $teacher = $schoolClass->teacher;

            return [
                'class_id' => $schoolClass->id,
                'class_title' => $schoolClass->title,
                'subject' => $schoolClass->subject ?? '—',
                'teacher_name' => $teacher !== null ? $teacher->name : (string) __('Unassigned'),
                'sessions_count' => (int) ($sessionCounts[$schoolClass->id] ?? 0),
                'enrolled_count' => (int) $schoolClass->getAttribute('enrolled_count'),
                'present_count' => $present,
                'late_count' => $late,
                'absent_count' => $absent,
                'excused_count' => $excused,
                'total_records' => $total,
                'attendance_rate' => $rate,
            ];
        })->values();
    }

    /**
     * Build attendance summary grouped by student for a given filter set.
     *
     * @return Collection<int, array{
     *     student_id: int,
     *     student_code: string,
     *     full_name: string,
     *     status: string,
     *     classes_summary: string,
     *     present_count: int,
     *     late_count: int,
     *     absent_count: int,
     *     excused_count: int,
     *     total_records: int,
     *     attendance_rate: float
     * }>
     */
    public function getStudentSummaryReport(
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): Collection {
        $recordQuery = AttendanceRecord::query()
            ->join('class_sessions', 'attendance_records.session_id', '=', 'class_sessions.id')
            ->join('school_classes', 'class_sessions.class_id', '=', 'school_classes.id')
            ->where('attendance_records.institution_id', $institutionId)
            ->where('class_sessions.status', '!=', 'cancelled')
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '<=', $toDate))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_sessions.class_id', $classId))
            ->when($teacherId !== null, fn (Builder $q) => $q->where('school_classes.teacher_id', $teacherId));

        $statusRows = (clone $recordQuery)
            ->selectRaw('attendance_records.student_id as student_id, attendance_records.status as status, COUNT(*) as agg')
            ->groupBy('attendance_records.student_id', 'attendance_records.status')
            ->get();

        /** @var array<int, array<string, int>> $countsByStudent */
        $countsByStudent = [];
        foreach ($statusRows as $row) {
            $sid = (int) $row->getAttribute('student_id');
            $rawStatus = $row->getAttribute('status');
            $statusKey = $rawStatus instanceof AttendanceStatus ? $rawStatus->value : (string) $rawStatus;
            $countsByStudent[$sid][$statusKey] = (int) $row->getAttribute('agg');
        }

        $recordStudentIds = array_keys($countsByStudent);

        $students = Student::query()
            ->with(['classes' => fn ($q) => $q->when($teacherId !== null, fn ($cq) => $cq->where('teacher_id', $teacherId))])
            ->where('institution_id', $institutionId)
            ->where(function (Builder $q) use ($recordStudentIds, $classId, $teacherId): void {
                if (! empty($recordStudentIds)) {
                    $q->whereIn('id', $recordStudentIds);
                }

                if ($classId !== null || $teacherId !== null) {
                    $method = ! empty($recordStudentIds) ? 'orWhereHas' : 'whereHas';
                    $q->{$method}('enrollments', function (Builder $eq) use ($classId, $teacherId): void {
                        $eq->where('status', EnrollmentStatus::Active->value)
                            ->when($classId !== null, fn (Builder $cq) => $cq->where('class_id', $classId))
                            ->when($teacherId !== null, fn (Builder $cq) => $cq->whereHas(
                                'schoolClass',
                                fn (Builder $scq) => $scq->where('teacher_id', $teacherId)
                            ));
                    });
                } elseif (empty($recordStudentIds)) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when($search !== null && trim($search) !== '', fn (Builder $q) => $this->applyStudentSearchFilter($q, (string) $search))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return $students->map(function (Student $student) use ($countsByStudent): array {
            $counts = $countsByStudent[$student->id] ?? [];
            $present = $counts[AttendanceStatus::Present->value] ?? 0;
            $late = $counts[AttendanceStatus::Late->value] ?? 0;
            $absent = $counts[AttendanceStatus::Absent->value] ?? 0;
            $excused = $counts[AttendanceStatus::Excused->value] ?? 0;
            $total = $present + $late + $absent + $excused;
            $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0;

            return [
                'student_id' => $student->id,
                'student_code' => $student->student_code,
                'full_name' => $student->full_name,
                'status' => $student->status->label(),
                'classes_summary' => $student->classes->pluck('title')->take(3)->implode(', ') ?: '—',
                'present_count' => $present,
                'late_count' => $late,
                'absent_count' => $absent,
                'excused_count' => $excused,
                'total_records' => $total,
                'attendance_rate' => $rate,
            ];
        })->values();
    }

    /**
     * Build the base query for detailed attendance records by date, class, student, and status.
     *
     * @return Builder<AttendanceRecord>
     */
    public function buildDateLogQuery(
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): Builder {
        return AttendanceRecord::query()
            ->select('attendance_records.*')
            ->join('class_sessions', 'attendance_records.session_id', '=', 'class_sessions.id')
            ->join('school_classes', 'class_sessions.class_id', '=', 'school_classes.id')
            ->with(['student.guardians.user', 'session.schoolClass', 'scannedBy'])
            ->where('attendance_records.institution_id', $institutionId)
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '<=', $toDate))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_sessions.class_id', $classId))
            ->when($teacherId !== null, fn (Builder $q) => $q->where('school_classes.teacher_id', $teacherId))
            ->when($studentId !== null, fn (Builder $q) => $q->where('attendance_records.student_id', $studentId))
            ->when($status !== null && $status !== '' && $status !== 'all', fn (Builder $q) => $q->where('attendance_records.status', $status))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $q->whereHas('student', fn (Builder $sq) => $this->applyStudentSearchFilter($sq, (string) $search));
            })
            ->orderByDesc('class_sessions.date')
            ->orderByDesc('attendance_records.scanned_at')
            ->orderByDesc('attendance_records.id');
    }

    /**
     * Compute KPI totals matching the selected filters.
     *
     * @return array{total_records: int, present: int, late: int, absent: int, excused: int, attendance_rate: float, unnotified_absences: int}
     */
    public function getKpiSummary(
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): array {
        $baseQuery = AttendanceRecord::query()
            ->join('class_sessions', 'attendance_records.session_id', '=', 'class_sessions.id')
            ->join('school_classes', 'class_sessions.class_id', '=', 'school_classes.id')
            ->where('attendance_records.institution_id', $institutionId)
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '<=', $toDate))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_sessions.class_id', $classId))
            ->when($teacherId !== null, fn (Builder $q) => $q->where('school_classes.teacher_id', $teacherId))
            ->when($studentId !== null, fn (Builder $q) => $q->where('attendance_records.student_id', $studentId))
            ->when($status !== null && $status !== '' && $status !== 'all', fn (Builder $q) => $q->where('attendance_records.status', $status))
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $q->whereHas('student', fn (Builder $sq) => $this->applyStudentSearchFilter($sq, (string) $search));
            });

        $statusCounts = (clone $baseQuery)
            ->selectRaw('attendance_records.status as status, COUNT(*) as agg')
            ->groupBy('attendance_records.status')
            ->get();

        $counts = [
            AttendanceStatus::Present->value => 0,
            AttendanceStatus::Late->value => 0,
            AttendanceStatus::Absent->value => 0,
            AttendanceStatus::Excused->value => 0,
        ];

        foreach ($statusCounts as $row) {
            $rawStatus = $row->getAttribute('status');
            $key = $rawStatus instanceof AttendanceStatus ? $rawStatus->value : (string) $rawStatus;
            $counts[$key] = (int) $row->getAttribute('agg');
        }

        $present = $counts[AttendanceStatus::Present->value];
        $late = $counts[AttendanceStatus::Late->value];
        $absent = $counts[AttendanceStatus::Absent->value];
        $excused = $counts[AttendanceStatus::Excused->value];
        $total = $present + $late + $absent + $excused;
        $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0;

        $unnotifiedAbsences = (clone $baseQuery)
            ->where('attendance_records.status', AttendanceStatus::Absent->value)
            ->whereNull('attendance_records.absence_notified_at')
            ->count();

        return [
            'total_records' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'attendance_rate' => $rate,
            'unnotified_absences' => $unnotifiedAbsences,
        ];
    }

    /**
     * Prepare structured tabular dataset for CSV, XLSX, or PDF rendering.
     *
     * @return array{
     *     title: string,
     *     headings: array<int, string>,
     *     rows: array<int, array<int, string|int|float>>,
     *     summary: array{total_records: int, present: int, late: int, absent: int, excused: int, attendance_rate: float, unnotified_absences: int}
     * }
     */
    public function prepareReportTable(
        string $reportMode,
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): array {
        $summary = $this->getKpiSummary(
            $institutionId,
            $fromDate,
            $toDate,
            $classId,
            $studentId,
            $status,
            $search,
            $teacherId,
        );

        if ($reportMode === 'class') {
            $data = $this->getClassSummaryReport($institutionId, $fromDate, $toDate, $classId, $teacherId, $search);
            $headings = [
                (string) __('Class'),
                (string) __('Subject'),
                (string) __('Teacher'),
                (string) __('Sessions'),
                (string) __('Active Enrolled'),
                (string) __('Present'),
                (string) __('Late'),
                (string) __('Absent'),
                (string) __('Excused'),
                (string) __('Total Records'),
                (string) __('Attendance Rate (%)'),
            ];

            $rows = $data->map(fn (array $row): array => [
                (string) $row['class_title'],
                (string) $row['subject'],
                (string) $row['teacher_name'],
                (int) $row['sessions_count'],
                (int) $row['enrolled_count'],
                (int) $row['present_count'],
                (int) $row['late_count'],
                (int) $row['absent_count'],
                (int) $row['excused_count'],
                (int) $row['total_records'],
                number_format((float) $row['attendance_rate'], 1).'%',
            ])->all();

            return [
                'title' => (string) __('Class Attendance Summary Report'),
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $summary,
            ];
        }

        if ($reportMode === 'student') {
            $data = $this->getStudentSummaryReport($institutionId, $fromDate, $toDate, $classId, $search, $teacherId);
            $headings = [
                (string) __('Student Code'),
                (string) __('Student Name'),
                (string) __('Status'),
                (string) __('Classes'),
                (string) __('Present'),
                (string) __('Late'),
                (string) __('Absent'),
                (string) __('Excused'),
                (string) __('Total Records'),
                (string) __('Attendance Rate (%)'),
            ];

            $rows = $data->map(fn (array $row): array => [
                (string) $row['student_code'],
                (string) $row['full_name'],
                (string) $row['status'],
                (string) $row['classes_summary'],
                (int) $row['present_count'],
                (int) $row['late_count'],
                (int) $row['absent_count'],
                (int) $row['excused_count'],
                (int) $row['total_records'],
                number_format((float) $row['attendance_rate'], 1).'%',
            ])->all();

            return [
                'title' => (string) __('Student Attendance Summary Report'),
                'headings' => $headings,
                'rows' => $rows,
                'summary' => $summary,
            ];
        }

        $records = $this->buildDateLogQuery(
            $institutionId,
            $fromDate,
            $toDate,
            $classId,
            $studentId,
            $status,
            $search,
            $teacherId,
        )->get();

        $headings = [
            (string) __('Date'),
            (string) __('Session Time'),
            (string) __('Class'),
            (string) __('Student Code'),
            (string) __('Student Name'),
            (string) __('Attendance Status'),
            (string) __('Method'),
            (string) __('Check-in Time'),
            (string) __('Parent Notified'),
            (string) __('Notes'),
        ];

        $rows = $records->map(function (AttendanceRecord $record): array {
            $session = $record->session;
            $schoolClass = $session !== null ? $session->schoolClass : null;
            $student = $record->student;

            return [
                $session !== null ? $session->date->format('Y-m-d') : '—',
                $session !== null ? substr((string) $session->starts_at, 0, 5).' - '.substr((string) $session->ends_at, 0, 5) : '—',
                $schoolClass !== null ? $schoolClass->title : '—',
                $student !== null ? $student->student_code : '—',
                $student !== null ? $student->full_name : '—',
                $record->status->label(),
                $record->method->label(),
                $record->scanned_at !== null ? $record->scanned_at->format('Y-m-d H:i') : '—',
                $record->absence_notified_at !== null ? $record->absence_notified_at->format('Y-m-d H:i') : ($record->status === AttendanceStatus::Absent ? (string) __('Pending') : '—'),
                $record->manual_reason ?? '—',
            ];
        })->all();

        return [
            'title' => (string) __('Detailed Attendance Ledger Report'),
            'headings' => $headings,
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Stream attendance report as CSV (UTF-8 BOM for spreadsheet compatibility).
     */
    public function exportCsv(
        string $reportMode,
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable(
            $reportMode,
            $institutionId,
            $fromDate,
            $toDate,
            $classId,
            $studentId,
            $status,
            $search,
            $teacherId,
        );

        $filename = 'attendance-'.$reportMode.'-'.now()->format('Ymd-His').'.csv';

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

    /**
     * Download attendance report as XLSX using Maatwebsite\Excel.
     */
    public function exportXlsx(
        string $reportMode,
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): BinaryFileResponse {
        $table = $this->prepareReportTable(
            $reportMode,
            $institutionId,
            $fromDate,
            $toDate,
            $classId,
            $studentId,
            $status,
            $search,
            $teacherId,
        );

        $filename = 'attendance-'.$reportMode.'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(
            new AttendanceReportExport($table['headings'], $table['rows'], $table['title']),
            $filename
        );
    }

    /**
     * Stream attendance report as formatted landscape A4 PDF using DomPDF.
     */
    public function exportPdf(
        string $reportMode,
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $studentId = null,
        ?string $status = null,
        ?string $search = null,
        ?int $teacherId = null,
    ): StreamedResponse {
        $table = $this->prepareReportTable(
            $reportMode,
            $institutionId,
            $fromDate,
            $toDate,
            $classId,
            $studentId,
            $status,
            $search,
            $teacherId,
        );

        $institution = Institution::find($institutionId);
        $periodParts = array_filter([$fromDate, $toDate]);
        $periodLabel = ! empty($periodParts) ? implode(' -> ', $periodParts) : (string) __('All Dates');

        $filters = [];
        if ($classId !== null) {
            $className = SchoolClass::where('institution_id', $institutionId)->where('id', $classId)->value('title');
            if ($className !== null) {
                $filters[] = __('Class: :class', ['class' => $className]);
            }
        }
        if ($status !== null && $status !== '' && $status !== 'all') {
            $filters[] = __('Status: :status', ['status' => ucfirst($status)]);
        }
        if ($search !== null && trim($search) !== '') {
            $filters[] = __('Search: :term', ['term' => trim($search)]);
        }

        $pdf = Pdf::loadView('pdf.attendance-report', [
            'institutionName' => $institution !== null ? $institution->name : (string) __('Learning Management System'),
            'title' => $table['title'],
            'generatedAt' => now()->format('Y-m-d H:i'),
            'periodLabel' => $periodLabel,
            'filterSummary' => implode(' | ', $filters),
            'headings' => $table['headings'],
            'rows' => $table['rows'],
            'summary' => $table['summary'],
        ])->setPaper('a4', 'landscape');

        $filename = 'attendance-'.$reportMode.'-'.now()->format('Ymd-His').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Dispatch idempotent parent/guardian absence alerts for unnotified absent records.
     *
     * @return array{records_processed: int, guardians_notified: int}
     */
    public function dispatchAbsenceNotifications(
        int $institutionId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $classId = null,
        ?int $sessionId = null,
        ?int $teacherId = null,
    ): array {
        $records = AttendanceRecord::query()
            ->select('attendance_records.*')
            ->join('class_sessions', 'attendance_records.session_id', '=', 'class_sessions.id')
            ->join('school_classes', 'class_sessions.class_id', '=', 'school_classes.id')
            ->with(['student.guardians.user', 'session.schoolClass'])
            ->where('attendance_records.institution_id', $institutionId)
            ->where('attendance_records.status', AttendanceStatus::Absent->value)
            ->whereNull('attendance_records.absence_notified_at')
            ->where('class_sessions.status', '!=', 'cancelled')
            ->when($sessionId !== null, fn (Builder $q) => $q->where('attendance_records.session_id', $sessionId))
            ->when($classId !== null, fn (Builder $q) => $q->where('class_sessions.class_id', $classId))
            ->when($teacherId !== null, fn (Builder $q) => $q->where('school_classes.teacher_id', $teacherId))
            ->when($fromDate !== null && $fromDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn (Builder $q) => $q->whereDate('class_sessions.date', '<=', $toDate))
            ->get();

        $recordsProcessed = 0;
        $guardiansNotified = 0;

        foreach ($records as $record) {
            $student = $record->student;
            $session = $record->session;
            $schoolClass = $session?->schoolClass;

            if ($student === null || $session === null) {
                continue;
            }

            /** @var Collection<int, User> $guardianUsers */
            $guardianUsers = $student->guardians
                ->pluck('user')
                ->filter(fn ($user): bool => $user instanceof User)
                ->unique('id')
                ->values();

            foreach ($guardianUsers as $guardianUser) {
                $guardianUser->notify(new ParentAbsenceNotification($record));

                // Dispatch SMS/WhatsApp channels via NotificationService when configured and phone present
                if (! empty($guardianUser->phone)) {
                    $title = (string) __('Absence Alert');
                    $message = (string) __(':student missed :class on :date.', [
                        'student' => $student->full_name,
                        'class' => $schoolClass !== null ? $schoolClass->title : __('Class'),
                        'date' => $session->date->format('Y-m-d'),
                    ]);

                    $this->notificationService->send(
                        user: $guardianUser,
                        eventType: 'absence_alert',
                        title: $title,
                        message: $message,
                        data: [
                            'attendance_record_id' => $record->id,
                            'student_id' => $student->id,
                            'session_id' => $session->id,
                        ],
                        url: route('parent.dashboard'),
                        overrideChannels: ['sms', 'whatsapp'],
                    );
                }

                $guardiansNotified++;
            }

            $record->forceFill(['absence_notified_at' => now()])->save();
            $recordsProcessed++;
        }

        if ($recordsProcessed > 0) {
            Log::info('[AttendanceReportService] Dispatched parent absence notifications', [
                'institution_id' => $institutionId,
                'records_processed' => $recordsProcessed,
                'guardians_notified' => $guardiansNotified,
            ]);
        }

        return [
            'records_processed' => $recordsProcessed,
            'guardians_notified' => $guardiansNotified,
        ];
    }

    /**
     * Filter a Student query across first name, last name, and student code (multi-word friendly).
     *
     * @param  Builder<Student>  $query
     */
    private function applyStudentSearchFilter(Builder $query, string $search): void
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
