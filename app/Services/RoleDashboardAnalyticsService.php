<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityStatus;
use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuizAttemptStatus;
use App\Enums\ReprintRequestStatus;
use App\Enums\ScanResult;
use App\Enums\StudentStatus;
use App\Models\Activity;
use App\Models\ActivitySubmission;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\QuizAttempt;
use App\Models\ReprintRequest;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class RoleDashboardAnalyticsService
{
    public function __construct(
        private FeeCalculationService $feeCalculationService,
    ) {}

    /**
     * Build live KPIs and Chart.js datasets for the Admin / Super Admin dashboard.
     *
     * @return array{
     *     kpis: array{
     *         total_students: int,
     *         active_classes: int,
     *         attendance_today_rate: string,
     *         pending_approvals: int
     *     },
     *     charts: array{
     *         attendance_trend: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *         monthly_revenue: array{labels: list<string>, datasets: list<array<string, mixed>>}
     *     }
     * }
     */
    public function getAdminAnalytics(int $institutionId): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $today = Carbon::now($tz)->startOfDay();
        $todayDate = $today->toDateString();

        $totalStudents = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereNotIn('status', [StudentStatus::Rejected->value, StudentStatus::Left->value])
            ->count();

        $activeClasses = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->count();

        $pendingApprovals = User::query()
            ->where('institution_id', $institutionId)
            ->where('status', 'pending')
            ->count();

        // 7-day attendance breakdown
        $startDate = $today->copy()->subDays(6)->toDateString();
        $sessionDates = ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $todayDate)
            ->pluck('date', 'id');

        $sessionIds = $sessionDates->keys()->all();
        $attendanceRows = $sessionIds !== []
            ? AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('session_id', $sessionIds)
                ->get(['session_id', 'status'])
            : collect();

        $dailyBuckets = [];
        $dayLabels = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $key = $d->toDateString();
            $dayLabels[] = $d->format('M j');
            $dailyBuckets[$key] = ['present' => 0, 'late' => 0, 'absent' => 0];
        }

        $todayTotal = 0;
        $todayPresentOrLate = 0;

        foreach ($attendanceRows as $record) {
            $rawDate = $sessionDates->get($record->session_id);
            $dateKey = $rawDate instanceof Carbon ? $rawDate->toDateString() : (string) $rawDate;
            if (! isset($dailyBuckets[$dateKey])) {
                continue;
            }

            $statusVal = $record->status instanceof AttendanceStatus ? $record->status->value : (string) $record->status;
            if (isset($dailyBuckets[$dateKey][$statusVal])) {
                $dailyBuckets[$dateKey][$statusVal]++;
            }

            if ($dateKey === $todayDate) {
                $todayTotal++;
                if (in_array($statusVal, [AttendanceStatus::Present->value, AttendanceStatus::Late->value], true)) {
                    $todayPresentOrLate++;
                }
            }
        }

        $attendanceRate = $todayTotal > 0
            ? number_format(($todayPresentOrLate / $todayTotal) * 100, 1).'%'
            : '0%';

        // 6-month approved fee collection trend
        $monthStart = $today->copy()->startOfMonth()->subMonths(5);
        $monthKeys = [];
        $monthLabels = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $today->copy()->startOfMonth()->subMonths($i);
            $key = $m->format('Y-m');
            $monthKeys[$key] = 0.0;
            $monthLabels[] = $m->format('M Y');
        }

        $approvedPayments = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Paid->value)
            ->whereDate('month', '>=', $monthStart->toDateString())
            ->get(['month', 'amount']);

        foreach ($approvedPayments as $payment) {
            $mKey = $payment->month->format('Y-m');

            if (isset($monthKeys[$mKey])) {
                $monthKeys[$mKey] += (float) $payment->amount;
            }
        }

        return [
            'kpis' => [
                'total_students' => $totalStudents,
                'active_classes' => $activeClasses,
                'attendance_today_rate' => $attendanceRate,
                'pending_approvals' => $pendingApprovals,
            ],
            'charts' => [
                'attendance_trend' => [
                    'labels' => $dayLabels,
                    'datasets' => [
                        [
                            'label' => (string) __('Present'),
                            'data' => array_column($dailyBuckets, 'present'),
                            'borderColor' => '#10b981',
                            'backgroundColor' => 'rgba(16, 185, 129, 0.15)',
                            'tension' => 0.35,
                            'fill' => true,
                        ],
                        [
                            'label' => (string) __('Late'),
                            'data' => array_column($dailyBuckets, 'late'),
                            'borderColor' => '#f59e0b',
                            'backgroundColor' => 'rgba(245, 158, 11, 0.12)',
                            'tension' => 0.35,
                            'fill' => false,
                        ],
                        [
                            'label' => (string) __('Absent'),
                            'data' => array_column($dailyBuckets, 'absent'),
                            'borderColor' => '#ef4444',
                            'backgroundColor' => 'rgba(239, 68, 68, 0.12)',
                            'tension' => 0.35,
                            'fill' => false,
                        ],
                    ],
                ],
                'monthly_revenue' => [
                    'labels' => $monthLabels,
                    'datasets' => [
                        [
                            'label' => (string) __('Approved Collections'),
                            'data' => array_values($monthKeys),
                            'backgroundColor' => '#4f46e5',
                            'borderRadius' => 8,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build Chart.js datasets for the Teacher & Lecturer dashboard.
     *
     * @param  EloquentCollection<int, SchoolClass>  $myClasses
     * @return array{
     *     class_enrollments: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *     grading_pipeline: array{labels: list<string>, datasets: list<array<string, mixed>>}
     * }
     */
    public function getTeacherAnalytics(User $teacher, int $institutionId, EloquentCollection $myClasses): array
    {
        $classLabels = [];
        $classCounts = [];
        $classIds = [];

        foreach ($myClasses as $class) {
            $classLabels[] = mb_strimwidth($class->title, 0, 24, '...');
            $classCounts[] = (int) ($class->enrollments_count ?? 0);
            $classIds[] = $class->id;
        }

        if ($classLabels === []) {
            $classLabels = [(string) __('No Assigned Classes')];
            $classCounts = [0];
        }

        $pendingSubmissions = 0;
        $gradedSubmissions = 0;

        if ($classIds !== []) {
            $assignmentIds = Assignment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('class_id', $classIds)
                ->pluck('id')
                ->all();

            if ($assignmentIds !== []) {
                $pendingSubmissions = AssignmentSubmission::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('assignment_id', $assignmentIds)
                    ->whereIn('status', [
                        AssignmentSubmissionStatus::Submitted->value,
                        AssignmentSubmissionStatus::Late->value,
                    ])
                    ->count();

                $gradedSubmissions = AssignmentSubmission::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('assignment_id', $assignmentIds)
                    ->where('status', AssignmentSubmissionStatus::Graded->value)
                    ->count();
            }
        }

        $pendingQuizGrading = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereHas('quiz', static fn ($q) => $q->where('created_by', $teacher->id))
            ->whereIn('status', [QuizAttemptStatus::Completed->value, QuizAttemptStatus::TimedOut->value])
            ->where('is_fully_graded', false)
            ->count();

        return [
            'class_enrollments' => [
                'labels' => $classLabels,
                'datasets' => [
                    [
                        'label' => (string) __('Active Students'),
                        'data' => $classCounts,
                        'backgroundColor' => '#4f46e5',
                        'borderRadius' => 8,
                    ],
                ],
            ],
            'grading_pipeline' => [
                'labels' => [
                    (string) __('Graded Submissions'),
                    (string) __('Pending Assignment Reviews'),
                    (string) __('Pending Quiz Marking'),
                ],
                'datasets' => [
                    [
                        'data' => [$gradedSubmissions, $pendingSubmissions, $pendingQuizGrading],
                        'backgroundColor' => ['#10b981', '#f59e0b', '#6366f1'],
                        'borderWidth' => 0,
                    ],
                ],
            ],
        ];
    }

    /**
     * Build live metrics and Chart.js datasets for the Parent / Guardian portal dashboard.
     *
     * @return array{
     *     children_count: int,
     *     attendance_label: string,
     *     active_group: string,
     *     activities_due: int,
     *     fee_status: string,
     *     charts: array{
     *         attendance_breakdown: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *         activity_completion: array{labels: list<string>, datasets: list<array<string, mixed>>}
     *     }
     * }
     */
    public function getParentAnalytics(User $parent, int $institutionId): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $today = Carbon::now($tz)->startOfDay();

        $guardian = Guardian::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'students' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class)
                    ->with(['classes' => static fn ($cq) => $cq->withoutGlobalScope(InstitutionScope::class)]),
            ])
            ->where('institution_id', $institutionId)
            ->where('user_id', $parent->id)
            ->first();

        $students = $guardian !== null ? $guardian->students : collect();
        $studentIds = $students->pluck('id')->all();

        $presentCount = 0;
        $lateCount = 0;
        $absentCount = 0;
        $todayAttendanceLabel = (string) __('No Scan Yet');
        $activeGroup = (string) __('Not Assigned');
        $activitiesCompleted = 0;
        $activitiesPending = 0;
        $feeStatus = (string) __('Up to Date');

        if ($students->isNotEmpty()) {
            $firstStudent = $students->first();
            $firstClass = $firstStudent instanceof Student ? $firstStudent->classes->first() : null;
            if ($firstClass !== null) {
                $activeGroup = $firstClass->title;
            }
        }

        if ($studentIds !== []) {
            $cutoff = $today->copy()->subDays(29)->toDateString();
            $records = AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
                ->with(['session' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class)])
                ->where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->whereHas('session', static fn ($sq) => $sq->whereDate('date', '>=', $cutoff))
                ->get();

            foreach ($records as $rec) {
                $statusVal = $rec->status->value;
                if ($statusVal === AttendanceStatus::Present->value) {
                    $presentCount++;
                } elseif ($statusVal === AttendanceStatus::Late->value) {
                    $lateCount++;
                } elseif ($statusVal === AttendanceStatus::Absent->value) {
                    $absentCount++;
                }

                $sessionDate = $rec->session !== null
                    ? $rec->session->date->toDateString()
                    : '';

                if ($sessionDate === $today->toDateString()) {
                    $todayAttendanceLabel = $rec->status->label();
                }
            }

            $enrolledClassIds = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->where('status', EnrollmentStatus::Active->value)
                ->pluck('class_id')
                ->unique()
                ->all();

            if ($enrolledClassIds !== []) {
                $publishedActivities = Activity::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('class_id', $enrolledClassIds)
                    ->where('status', ActivityStatus::Published->value)
                    ->count();

                $submittedActivities = ActivitySubmission::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('student_id', $studentIds)
                    ->distinct('activity_id')
                    ->count('activity_id');

                $publishedAssignments = Assignment::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('class_id', $enrolledClassIds)
                    ->where('status', AssignmentStatus::Published->value)
                    ->count();

                $submittedAssignments = AssignmentSubmission::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('student_id', $studentIds)
                    ->distinct('assignment_id')
                    ->count('assignment_id');

                $totalWork = $publishedActivities + $publishedAssignments;
                $activitiesCompleted = min($totalWork, $submittedActivities + $submittedAssignments);
                $activitiesPending = max(0, $totalWork - $activitiesCompleted);
            }

            $hasPaidCurrentMonth = Payment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->where('status', PaymentStatus::Paid->value)
                ->whereDate('month', '>=', $today->copy()->startOfMonth()->toDateString())
                ->exists();

            $hasPendingPayment = Payment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->where('status', PaymentStatus::Pending->value)
                ->exists();

            if ($hasPendingPayment) {
                $feeStatus = (string) __('Verification Pending');
            } elseif ($hasPaidCurrentMonth) {
                $feeStatus = (string) __('Paid');
            }
        }

        return [
            'children_count' => $students->count(),
            'attendance_label' => $todayAttendanceLabel,
            'active_group' => $activeGroup,
            'activities_due' => $activitiesPending,
            'fee_status' => $feeStatus,
            'charts' => [
                'attendance_breakdown' => [
                    'labels' => [(string) __('Present'), (string) __('Late'), (string) __('Absent')],
                    'datasets' => [
                        [
                            'data' => [$presentCount, $lateCount, $absentCount],
                            'backgroundColor' => ['#10b981', '#f59e0b', '#ef4444'],
                            'borderWidth' => 0,
                        ],
                    ],
                ],
                'activity_completion' => [
                    'labels' => [(string) __('Completed'), (string) __('Pending')],
                    'datasets' => [
                        [
                            'label' => (string) __('Tasks'),
                            'data' => [$activitiesCompleted, $activitiesPending],
                            'backgroundColor' => ['#10b981', '#f59e0b'],
                            'borderRadius' => 8,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build Chart.js datasets for the Student portal dashboard.
     *
     * @return array{
     *     attendance_breakdown: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *     quiz_scores: array{labels: list<string>, datasets: list<array<string, mixed>>}
     * }
     */
    public function getStudentAnalytics(?Student $student, int $institutionId): array
    {
        $presentCount = 0;
        $lateCount = 0;
        $absentCount = 0;
        $quizLabels = [];
        $quizPercentages = [];

        if ($student !== null) {
            $records = AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->get(['status']);

            foreach ($records as $rec) {
                $statusVal = $rec->status->value;
                if ($statusVal === AttendanceStatus::Present->value) {
                    $presentCount++;
                } elseif ($statusVal === AttendanceStatus::Late->value) {
                    $lateCount++;
                } elseif ($statusVal === AttendanceStatus::Absent->value) {
                    $absentCount++;
                }
            }

            $attempts = QuizAttempt::withoutGlobalScope(InstitutionScope::class)
                ->with(['quiz'])
                ->where('institution_id', $institutionId)
                ->where(static function ($q) use ($student): void {
                    $q->where('student_id', $student->id);
                    if ($student->user_id !== null) {
                        $q->orWhere('user_id', $student->user_id);
                    }
                })
                ->whereIn('status', [QuizAttemptStatus::Completed->value, QuizAttemptStatus::TimedOut->value])
                ->latest('completed_at')
                ->limit(8)
                ->get()
                ->reverse()
                ->values();

            foreach ($attempts as $attempt) {
                $quizLabels[] = $attempt->quiz !== null
                    ? mb_strimwidth($attempt->quiz->title, 0, 20, '...')
                    : (string) __('Quiz');
                $quizPercentages[] = round((float) $attempt->percentage, 1);
            }
        }

        if ($quizLabels === []) {
            $quizLabels = [(string) __('No Attempts')];
            $quizPercentages = [0.0];
        }

        return [
            'attendance_breakdown' => [
                'labels' => [(string) __('Present'), (string) __('Late'), (string) __('Absent')],
                'datasets' => [
                    [
                        'data' => [$presentCount, $lateCount, $absentCount],
                        'backgroundColor' => ['#10b981', '#f59e0b', '#ef4444'],
                        'borderWidth' => 0,
                    ],
                ],
            ],
            'quiz_scores' => [
                'labels' => $quizLabels,
                'datasets' => [
                    [
                        'label' => (string) __('Score (%)'),
                        'data' => $quizPercentages,
                        'borderColor' => '#4f46e5',
                        'backgroundColor' => 'rgba(79, 70, 229, 0.14)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                ],
            ],
        ];
    }

    /**
     * Build Chart.js datasets for the Cashier & Finance Desk dashboard.
     *
     * @return array{
     *     daily_collections: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *     slip_statuses: array{labels: list<string>, datasets: list<array<string, mixed>>}
     * }
     */
    public function getCashierAnalytics(int $institutionId, ?string $monthKey = null): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $today = Carbon::now($tz)->startOfDay();

        $dailyBuckets = [];
        $dayLabels = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $dailyBuckets[$d->toDateString()] = 0.0;
            $dayLabels[] = $d->format('M j');
        }

        $utcStart = $today->copy()->subDays(6)->startOfDay()->setTimezone('UTC');
        $recentApproved = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', PaymentStatus::Paid->value)
            ->where('reviewed_at', '>=', $utcStart)
            ->get(['reviewed_at', 'amount']);

        foreach ($recentApproved as $payment) {
            if ($payment->reviewed_at === null) {
                continue;
            }
            $localKey = $payment->reviewed_at->copy()->setTimezone($tz)->toDateString();
            if (isset($dailyBuckets[$localKey])) {
                $dailyBuckets[$localKey] += (float) $payment->amount;
            }
        }

        $statusQuery = Payment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId);
        if ($monthKey !== null && $monthKey !== '') {
            $statusQuery->whereDate('month', $monthKey);
        }
        $statusRows = $statusQuery->get(['status']);

        $pending = 0;
        $approved = 0;
        $rejected = 0;
        foreach ($statusRows as $row) {
            $statusVal = $row->status->value;
            if ($statusVal === PaymentStatus::Pending->value) {
                $pending++;
            } elseif ($statusVal === PaymentStatus::Paid->value) {
                $approved++;
            } elseif ($statusVal === PaymentStatus::Rejected->value) {
                $rejected++;
            }
        }

        return [
            'daily_collections' => [
                'labels' => $dayLabels,
                'datasets' => [
                    [
                        'label' => (string) __('Verified Amount'),
                        'data' => array_values($dailyBuckets),
                        'backgroundColor' => '#10b981',
                        'borderRadius' => 8,
                    ],
                ],
            ],
            'slip_statuses' => [
                'labels' => [(string) __('Pending'), (string) __('Approved'), (string) __('Rejected')],
                'datasets' => [
                    [
                        'data' => [$pending, $approved, $rejected],
                        'backgroundColor' => ['#f59e0b', '#10b981', '#ef4444'],
                        'borderWidth' => 0,
                    ],
                ],
            ],
        ];
    }

    /**
     * Build live KPIs, recent handouts, and Chart.js datasets for the Printing Staff dashboard.
     *
     * @return array{
     *     kpis: array{
     *         prints_today: int,
     *         reprint_requests_pending: int,
     *         printable_materials: int,
     *         unique_students_today: int
     *     },
     *     recent_records: EloquentCollection<int, PrintRecord>,
     *     charts: array{
     *         daily_volume: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *         reprint_statuses: array{labels: list<string>, datasets: list<array<string, mixed>>}
     *     }
     * }
     */
    public function getPrintingAnalytics(int $institutionId): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $today = Carbon::now($tz)->startOfDay();
        $todayKey = $today->toDateString();

        $utcStart = $today->copy()->subDays(6)->startOfDay()->setTimezone('UTC');
        $records = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('printed_at', '>=', $utcStart)
            ->get(['printed_at', 'copies', 'reprint_request_id', 'student_id']);

        $initialBuckets = [];
        $reprintBuckets = [];
        $dayLabels = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $key = $d->toDateString();
            $initialBuckets[$key] = 0;
            $reprintBuckets[$key] = 0;
            $dayLabels[] = $d->format('M j');
        }

        $printsToday = 0;
        $todayStudents = [];

        foreach ($records as $record) {
            $localKey = $record->printed_at->copy()->setTimezone($tz)->toDateString();
            $copies = (int) $record->copies;

            if (isset($initialBuckets[$localKey])) {
                if ($record->reprint_request_id !== null) {
                    $reprintBuckets[$localKey] += $copies;
                } else {
                    $initialBuckets[$localKey] += $copies;
                }
            }

            if ($localKey === $todayKey) {
                $printsToday += $copies;
                $todayStudents[$record->student_id] = true;
            }
        }

        $reprints = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->get(['status']);

        $pendingReprints = 0;
        $approvedReprints = 0;
        $rejectedReprints = 0;
        foreach ($reprints as $req) {
            $val = $req->status->value;
            if ($val === ReprintRequestStatus::Pending->value) {
                $pendingReprints++;
            } elseif ($val === ReprintRequestStatus::Approved->value) {
                $approvedReprints++;
            } elseif ($val === ReprintRequestStatus::Rejected->value) {
                $rejectedReprints++;
            }
        }

        $printableMaterials = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('is_printable', true)
            ->count();

        /** @var EloquentCollection<int, PrintRecord> $recentRecords */
        $recentRecords = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'student' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'material' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'schoolClass' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
            ])
            ->where('institution_id', $institutionId)
            ->latest('printed_at')
            ->limit(8)
            ->get();

        return [
            'kpis' => [
                'prints_today' => $printsToday,
                'reprint_requests_pending' => $pendingReprints,
                'printable_materials' => $printableMaterials,
                'unique_students_today' => count($todayStudents),
            ],
            'recent_records' => $recentRecords,
            'charts' => [
                'daily_volume' => [
                    'labels' => $dayLabels,
                    'datasets' => [
                        [
                            'label' => (string) __('Initial Prints'),
                            'data' => array_values($initialBuckets),
                            'backgroundColor' => '#4f46e5',
                            'borderRadius' => 6,
                        ],
                        [
                            'label' => (string) __('Reprints'),
                            'data' => array_values($reprintBuckets),
                            'backgroundColor' => '#f59e0b',
                            'borderRadius' => 6,
                        ],
                    ],
                ],
                'reprint_statuses' => [
                    'labels' => [(string) __('Pending'), (string) __('Approved'), (string) __('Rejected')],
                    'datasets' => [
                        [
                            'data' => [$pendingReprints, $approvedReprints, $rejectedReprints],
                            'backgroundColor' => ['#f59e0b', '#10b981', '#ef4444'],
                            'borderWidth' => 0,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build Chart.js datasets for the Attendance Marshal dashboard.
     *
     * @return array{
     *     scan_results: array{labels: list<string>, datasets: list<array<string, mixed>>},
     *     status_mix: array{labels: list<string>, datasets: list<array<string, mixed>>}
     * }
     */
    public function getAttendanceAnalytics(int $institutionId, string $dateFilter): array
    {
        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $targetDate = $dateFilter !== '' ? $dateFilter : Carbon::now($tz)->toDateString();

        $utcStart = Carbon::parse($targetDate, $tz)->startOfDay()->setTimezone('UTC');
        $utcEnd = Carbon::parse($targetDate, $tz)->endOfDay()->setTimezone('UTC');

        $scans = ScanLog::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereBetween('created_at', [$utcStart, $utcEnd])
            ->get(['result']);

        $okCount = 0;
        $dupCount = 0;
        $windowCount = 0;
        $blockedCount = 0;

        foreach ($scans as $scan) {
            $res = $scan->result->value;
            if ($res === ScanResult::Ok->value) {
                $okCount++;
            } elseif ($res === ScanResult::Duplicate->value) {
                $dupCount++;
            } elseif ($res === ScanResult::OutsideWindow->value) {
                $windowCount++;
            } else {
                $blockedCount++;
            }
        }

        $attendanceRows = AttendanceRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereHas('session', static fn ($q) => $q->whereDate('date', $targetDate))
            ->get(['status']);

        $present = 0;
        $late = 0;
        $absent = 0;

        foreach ($attendanceRows as $row) {
            $val = $row->status->value;
            if ($val === AttendanceStatus::Present->value) {
                $present++;
            } elseif ($val === AttendanceStatus::Late->value) {
                $late++;
            } elseif ($val === AttendanceStatus::Absent->value) {
                $absent++;
            }
        }

        return [
            'scan_results' => [
                'labels' => [
                    (string) __('Marked OK'),
                    (string) __('Duplicate'),
                    (string) __('Outside Window'),
                    (string) __('Blocked / Denied'),
                ],
                'datasets' => [
                    [
                        'label' => (string) __('Gate Scans'),
                        'data' => [$okCount, $dupCount, $windowCount, $blockedCount],
                        'backgroundColor' => ['#10b981', '#f59e0b', '#6366f1', '#ef4444'],
                        'borderRadius' => 8,
                    ],
                ],
            ],
            'status_mix' => [
                'labels' => [(string) __('Present'), (string) __('Late'), (string) __('Absent')],
                'datasets' => [
                    [
                        'data' => [$present, $late, $absent],
                        'backgroundColor' => ['#10b981', '#f59e0b', '#ef4444'],
                        'borderWidth' => 0,
                    ],
                ],
            ],
        ];
    }
}
