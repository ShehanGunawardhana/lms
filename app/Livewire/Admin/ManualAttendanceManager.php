<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.app')]
class ManualAttendanceManager extends Component
{
    use AuthorizesRequests;

    public ?int $selectedClassId = null;

    public string $selectedDate = '';

    public ?int $selectedSessionId = null;

    public string $studentSearch = '';

    // Single Student Manual Mark / Edit Modal
    public bool $showMarkModal = false;

    public ?int $markingStudentId = null;

    public string $markingStatus = 'present';

    public string $markingReason = '';

    // Bulk Unmarked Absent Modal
    public bool $showBulkAbsentModal = false;

    public string $bulkAbsentReason = 'Session concluded; unmarked enrolled students recorded absent.';

    public function mount(?int $session = null, ?int $student = null): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            abort(403, __('Manual attendance overrides are restricted to institution administrators.'));
        }

        $institutionId = current_institution_id() ?? ($user->institution_id ?? 1);
        $timezone = $this->resolveTimezone((int) $institutionId);
        $this->selectedDate = Carbon::now($timezone)->toDateString();

        $sessionId = $session ?? (request()->has('session') ? (int) request()->query('session') : null);
        if ($sessionId) {
            $sess = ClassSession::where('institution_id', $institutionId)->find($sessionId);
            if ($sess !== null) {
                $this->selectedClassId = $sess->class_id;
                $this->selectedDate = $sess->date->format('Y-m-d');
                $this->selectedSessionId = $sess->id;
            }
        }

        if ($this->selectedSessionId === null) {
            $firstSession = ClassSession::where('institution_id', $institutionId)
                ->whereDate('date', $this->selectedDate)
                ->where('status', '!=', 'cancelled')
                ->orderBy('starts_at')
                ->first();

            if ($firstSession !== null) {
                $this->selectedClassId = $firstSession->class_id;
                $this->selectedSessionId = $firstSession->id;
            }
        }

        $studentId = $student ?? (request()->has('student') ? (int) request()->query('student') : null);
        if ($studentId && $this->selectedSessionId !== null) {
            $this->openMarkModal($studentId);
        }
    }

    public function updatedSelectedClassId(): void
    {
        $institutionId = current_institution_id() ?? 1;
        $first = ClassSession::where('institution_id', $institutionId)
            ->when($this->selectedClassId, fn ($q) => $q->where('class_id', $this->selectedClassId))
            ->when($this->selectedDate !== '', fn ($q) => $q->whereDate('date', $this->selectedDate))
            ->where('status', '!=', 'cancelled')
            ->orderBy('starts_at')
            ->first();

        $this->selectedSessionId = $first?->id;
    }

    public function updatedSelectedDate(): void
    {
        $this->updatedSelectedClassId();
    }

    public function openMarkModal(int $studentId): void
    {
        $this->authorize('markManual', AttendanceRecord::class);

        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);

        $this->markingStudentId = $student->id;

        // Pre-fill existing status if record already exists for the session
        $existing = $this->selectedSessionId
            ? AttendanceRecord::where('session_id', $this->selectedSessionId)->where('student_id', $student->id)->first()
            : null;

        $this->markingStatus = $existing !== null ? $existing->status->value : AttendanceStatus::Present->value;
        $this->markingReason = $existing !== null && $existing->manual_reason ? $existing->manual_reason : '';
        $this->resetErrorBag();
        $this->showMarkModal = true;
    }

    public function closeMarkModal(): void
    {
        $this->showMarkModal = false;
        $this->markingStudentId = null;
        $this->markingStatus = AttendanceStatus::Present->value;
        $this->markingReason = '';
        $this->resetErrorBag();
    }

    public function confirmMarkManual(AttendanceService $attendanceService): void
    {
        $this->authorize('markManual', AttendanceRecord::class);

        $this->validate([
            'selectedSessionId' => ['required', 'integer'],
            'markingStudentId' => ['required', 'integer'],
            'markingStatus' => ['required', 'string', 'in:present,late,absent,excused'],
            'markingReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'markingReason.required' => __('A written reason is mandatory for all manual attendance changes (§7.4).'),
            'markingReason.min' => __('Please provide at least 3 characters explaining the manual entry.'),
        ]);

        $institutionId = current_institution_id() ?? 1;
        $session = ClassSession::where('institution_id', $institutionId)->findOrFail($this->selectedSessionId);
        $student = Student::where('institution_id', $institutionId)->findOrFail($this->markingStudentId);

        /** @var User $actor */
        $actor = auth()->user();

        $attendanceService->markManual(
            session: $session,
            student: $student,
            status: AttendanceStatus::from($this->markingStatus),
            reason: $this->markingReason,
            actor: $actor
        );

        session()->flash('success', __('Manual attendance updated for :student (:status) with audit record.', [
            'student' => $student->full_name,
            'status' => AttendanceStatus::from($this->markingStatus)->label(),
        ]));

        $this->closeMarkModal();
    }

    public function openBulkAbsentModal(): void
    {
        $this->authorize('markManual', AttendanceRecord::class);
        $this->bulkAbsentReason = 'Session concluded; unmarked enrolled students recorded absent.';
        $this->resetErrorBag();
        $this->showBulkAbsentModal = true;
    }

    public function closeBulkAbsentModal(): void
    {
        $this->showBulkAbsentModal = false;
        $this->resetErrorBag();
    }

    public function confirmBulkAbsent(AttendanceService $attendanceService): void
    {
        $this->authorize('markManual', AttendanceRecord::class);

        $this->validate([
            'selectedSessionId' => ['required', 'integer'],
            'bulkAbsentReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $institutionId = current_institution_id() ?? 1;
        $session = ClassSession::where('institution_id', $institutionId)->findOrFail($this->selectedSessionId);

        /** @var User $actor */
        $actor = auth()->user();

        $markedCount = $attendanceService->markRemainingAbsentManual($session, $this->bulkAbsentReason, $actor);

        session()->flash('success', __(':count unmarked student(s) marked Absent manually and audit-logged.', [
            'count' => $markedCount,
        ]));

        $this->closeBulkAbsentModal();
    }

    public function render(): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? ($user !== null ? $user->institution_id : 1) ?? 1;
        $timezone = $this->resolveTimezone((int) $institutionId);

        $classes = SchoolClass::where('institution_id', $institutionId)
            ->orderBy('title')
            ->get(['id', 'title', 'subject']);

        $availableSessions = ClassSession::where('institution_id', $institutionId)
            ->when($this->selectedClassId, fn ($q) => $q->where('class_id', $this->selectedClassId))
            ->when($this->selectedDate !== '', fn ($q) => $q->whereDate('date', $this->selectedDate))
            ->where('status', '!=', 'cancelled')
            ->with('schoolClass')
            ->orderBy('starts_at')
            ->get();

        $currentSession = $this->selectedSessionId
            ? ClassSession::where('institution_id', $institutionId)->with('schoolClass')->find($this->selectedSessionId)
            : null;

        /** @var Collection<int, Student> $rosterStudents */
        $rosterStudents = new Collection;
        /** @var \Illuminate\Support\Collection<int, AttendanceRecord> $recordsByStudent */
        $recordsByStudent = collect();

        if ($currentSession !== null && $currentSession->schoolClass !== null) {
            $rosterQuery = $currentSession->schoolClass->students()
                ->wherePivot('status', EnrollmentStatus::Active->value)
                ->with('photo');

            if (trim($this->studentSearch) !== '') {
                $term = '%'.trim($this->studentSearch).'%';
                $rosterQuery->where(function ($q) use ($term) {
                    $q->where('students.first_name', 'like', $term)
                        ->orWhere('students.last_name', 'like', $term)
                        ->orWhere('students.student_code', 'like', $term);
                });
            }

            $rosterStudents = $rosterQuery->orderBy('students.first_name')->get();

            $recordsByStudent = AttendanceRecord::where('session_id', $currentSession->id)
                ->with('scannedBy')
                ->get()
                ->keyBy('student_id');
        }

        // Recent manual attendance audit entries (§7.4)
        $manualAuditLogs = Activity::where('event', 'attendance.manual')
            ->where('properties->institution_id', $institutionId)
            ->with('causer')
            ->latest('created_at')
            ->take(10)
            ->get();

        $markingStudent = $this->markingStudentId
            ? Student::where('institution_id', $institutionId)->find($this->markingStudentId)
            : null;

        return view('livewire.admin.manual-attendance-manager', [
            'classes' => $classes,
            'availableSessions' => $availableSessions,
            'currentSession' => $currentSession,
            'rosterStudents' => $rosterStudents,
            'recordsByStudent' => $recordsByStudent,
            'manualAuditLogs' => $manualAuditLogs,
            'markingStudent' => $markingStudent,
            'timezone' => $timezone,
            'attendanceStatuses' => AttendanceStatus::cases(),
        ]);
    }

    private function resolveTimezone(int $institutionId): string
    {
        $institution = Institution::find($institutionId);
        if ($institution !== null && ! empty($institution->timezone)) {
            return (string) $institution->timezone;
        }

        return (string) config('portal.timezone', config('app.timezone', 'UTC'));
    }
}
