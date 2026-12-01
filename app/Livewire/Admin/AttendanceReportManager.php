<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class AttendanceReportManager extends Component
{
    use WithPagination;

    public string $reportMode = 'class';

    public string $fromDate = '';

    public string $toDate = '';

    public ?int $classId = null;

    public ?int $studentId = null;

    public string $statusFilter = 'all';

    public string $search = '';

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
            RoleName::Teacher->value,
        ])) {
            abort(403, __('You do not have permission to view attendance reports.'));
        }

        $institutionId = current_institution_id() ?? ($user->institution_id ?? 1);
        $timezone = $this->resolveTimezone((int) $institutionId);
        $now = Carbon::now($timezone);

        $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        $this->toDate = $now->toDateString();

        $mode = request()->query('mode');
        if (is_string($mode) && in_array($mode, ['class', 'student', 'date'], true)) {
            $this->reportMode = $mode;
        }

        if (request()->filled('class_id')) {
            $this->classId = (int) request()->query('class_id');
        }

        if (request()->filled('student_id')) {
            $this->studentId = (int) request()->query('student_id');
            $this->reportMode = 'date';
        }
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    public function updatedClassId(): void
    {
        if ((int) $this->classId === 0) {
            $this->classId = null;
        }
        $this->resetPage();
    }

    public function updatedStudentId(): void
    {
        if ((int) $this->studentId === 0) {
            $this->studentId = null;
        }
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setReportMode(string $mode): void
    {
        if (in_array($mode, ['class', 'student', 'date'], true)) {
            $this->reportMode = $mode;
            $this->resetPage();
        }
    }

    public function inspectStudentLogs(int $studentId): void
    {
        $this->studentId = $studentId;
        $this->reportMode = 'date';
        $this->resetPage();
    }

    public function inspectClassLogs(int $classId): void
    {
        $this->classId = $classId;
        $this->reportMode = 'date';
        $this->resetPage();
    }

    public function clearStudentFocus(): void
    {
        $this->studentId = null;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? ($user->institution_id ?? 1);
        $timezone = $this->resolveTimezone((int) $institutionId);
        $now = Carbon::now($timezone);

        $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        $this->toDate = $now->toDateString();
        $this->classId = null;
        $this->studentId = null;
        $this->statusFilter = 'all';
        $this->search = '';
        $this->resetPage();
    }

    public function exportCsv(AttendanceReportService $reportService): StreamedResponse
    {
        $context = $this->resolveScopeContext();

        return $reportService->exportCsv(
            reportMode: $this->reportMode,
            institutionId: $context['institution_id'],
            fromDate: $this->fromDate !== '' ? $this->fromDate : null,
            toDate: $this->toDate !== '' ? $this->toDate : null,
            classId: $this->classId,
            studentId: $this->studentId,
            status: $this->statusFilter,
            search: $this->search !== '' ? $this->search : null,
            teacherId: $context['teacher_id'],
        );
    }

    public function exportXlsx(AttendanceReportService $reportService): BinaryFileResponse
    {
        $context = $this->resolveScopeContext();

        return $reportService->exportXlsx(
            reportMode: $this->reportMode,
            institutionId: $context['institution_id'],
            fromDate: $this->fromDate !== '' ? $this->fromDate : null,
            toDate: $this->toDate !== '' ? $this->toDate : null,
            classId: $this->classId,
            studentId: $this->studentId,
            status: $this->statusFilter,
            search: $this->search !== '' ? $this->search : null,
            teacherId: $context['teacher_id'],
        );
    }

    public function exportPdf(AttendanceReportService $reportService): StreamedResponse
    {
        $context = $this->resolveScopeContext();

        return $reportService->exportPdf(
            reportMode: $this->reportMode,
            institutionId: $context['institution_id'],
            fromDate: $this->fromDate !== '' ? $this->fromDate : null,
            toDate: $this->toDate !== '' ? $this->toDate : null,
            classId: $this->classId,
            studentId: $this->studentId,
            status: $this->statusFilter,
            search: $this->search !== '' ? $this->search : null,
            teacherId: $context['teacher_id'],
        );
    }

    public function sendAbsenceNotifications(AttendanceReportService $reportService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
            RoleName::Teacher->value,
        ])) {
            abort(403);
        }

        $context = $this->resolveScopeContext();

        $result = $reportService->dispatchAbsenceNotifications(
            institutionId: $context['institution_id'],
            fromDate: $this->fromDate !== '' ? $this->fromDate : null,
            toDate: $this->toDate !== '' ? $this->toDate : null,
            classId: $this->classId,
            teacherId: $context['teacher_id'],
        );

        if ($result['records_processed'] === 0) {
            session()->flash('info', __('All matching absent records have already been notified to parents.'));

            return;
        }

        activity()
            ->causedBy($user)
            ->withProperties([
                'institution_id' => $context['institution_id'],
                'records_processed' => $result['records_processed'],
                'guardians_notified' => $result['guardians_notified'],
                'from_date' => $this->fromDate,
                'to_date' => $this->toDate,
                'class_id' => $this->classId,
            ])
            ->log('Dispatched parent absence notifications');

        session()->flash('success', __('Processed :records absent record(s) and dispatched alerts to :guardians parent/guardian account(s).', [
            'records' => $result['records_processed'],
            'guardians' => $result['guardians_notified'],
        ]));
    }

    public function render(AttendanceReportService $reportService): View
    {
        $context = $this->resolveScopeContext();
        $institutionId = $context['institution_id'];
        $teacherId = $context['teacher_id'];

        $classes = SchoolClass::query()
            ->where('institution_id', $institutionId)
            ->when($teacherId !== null, fn ($q) => $q->where('teacher_id', $teacherId))
            ->orderBy('title')
            ->get();

        $focusedStudent = $this->studentId !== null
            ? Student::where('institution_id', $institutionId)->find($this->studentId)
            : null;

        $summary = $reportService->getKpiSummary(
            institutionId: $institutionId,
            fromDate: $this->fromDate !== '' ? $this->fromDate : null,
            toDate: $this->toDate !== '' ? $this->toDate : null,
            classId: $this->classId,
            studentId: $this->studentId,
            status: $this->statusFilter,
            search: $this->search !== '' ? $this->search : null,
            teacherId: $teacherId,
        );

        $classRows = $this->reportMode === 'class'
            ? $reportService->getClassSummaryReport(
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                teacherId: $teacherId,
                search: $this->search !== '' ? $this->search : null,
            )
            : collect();

        $studentRows = $this->reportMode === 'student'
            ? $reportService->getStudentSummaryReport(
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                search: $this->search !== '' ? $this->search : null,
                teacherId: $teacherId,
            )
            : collect();

        $dateLogs = $this->reportMode === 'date'
            ? $reportService->buildDateLogQuery(
                institutionId: $institutionId,
                fromDate: $this->fromDate !== '' ? $this->fromDate : null,
                toDate: $this->toDate !== '' ? $this->toDate : null,
                classId: $this->classId,
                studentId: $this->studentId,
                status: $this->statusFilter,
                search: $this->search !== '' ? $this->search : null,
                teacherId: $teacherId,
            )->paginate(20)
            : null;

        return view('livewire.admin.attendance-report-manager', [
            'classes' => $classes,
            'focusedStudent' => $focusedStudent,
            'summary' => $summary,
            'classRows' => $classRows,
            'studentRows' => $studentRows,
            'dateLogs' => $dateLogs,
            'statusCases' => AttendanceStatus::cases(),
            'isTeacherScoped' => $teacherId !== null,
        ]);
    }

    /**
     * @return array{institution_id: int, teacher_id: int|null}
     */
    private function resolveScopeContext(): array
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = (int) (current_institution_id() ?? ($user->institution_id ?? 1));

        $isAdminOrMarshal = $user !== null && $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ]);

        $teacherId = ($user !== null && ! $isAdminOrMarshal && $user->hasRole(RoleName::Teacher->value))
            ? (int) $user->id
            : null;

        return [
            'institution_id' => $institutionId,
            'teacher_id' => $teacherId,
        ];
    }

    private function resolveTimezone(int $institutionId): string
    {
        $institution = Institution::find($institutionId);
        $tz = $institution !== null ? ($institution->timezone ?? null) : null;

        return is_string($tz) && $tz !== '' ? $tz : (string) config('app.timezone', 'UTC');
    }
}
