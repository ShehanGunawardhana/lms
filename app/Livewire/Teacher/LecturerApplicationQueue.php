<?php

declare(strict_types=1);

namespace App\Livewire\Teacher;

use App\Contracts\SmsChannelInterface;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\SchoolClass;
use App\Notifications\ApplicationApprovedNotification;
use App\Notifications\ApplicationRejectedNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class LecturerApplicationQueue extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'applied';

    public ?int $classFilter = null;

    public ?int $selectedApplicationId = null;

    public bool $showDetailModal = false;

    public bool $showApproveModal = false;

    public bool $showRejectModal = false;

    public string $approvalNotes = '';

    public string $rejectionReason = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingClassFilter(): void
    {
        $this->resetPage();
    }

    public function viewApplication(int $id): void
    {
        $application = $this->getApplicationForUser($id);
        $this->selectedApplicationId = $application->id;
        $this->showDetailModal = true;
    }

    public function closeDetailModal(): void
    {
        $this->showDetailModal = false;
        $this->selectedApplicationId = null;
    }

    public function openApproveModal(int $id): void
    {
        $application = $this->getApplicationForUser($id);
        $this->selectedApplicationId = $application->id;
        $this->approvalNotes = '';
        $this->showApproveModal = true;
    }

    public function closeApproveModal(): void
    {
        $this->showApproveModal = false;
        $this->approvalNotes = '';
        $this->resetValidation();
    }

    public function approve(?int $id = null): void
    {
        $targetId = $id ?? $this->selectedApplicationId;
        if (! $targetId) {
            return;
        }

        $application = $this->getApplicationForUser($targetId);

        $notes = ! empty($this->approvalNotes) ? trim($this->approvalNotes) : null;

        $application->update([
            'status' => ApplicationStatus::LecturerApproved,
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_reason' => $notes,
        ]);

        $notification = new ApplicationApprovedNotification($application);

        if ($application->user !== null) {
            $application->user->notify($notification);
        }

        $targetEmail = $application->guardian_email ?: $application->student_email;
        if ($targetEmail) {
            Notification::route('mail', $targetEmail)->notify($notification);
        }

        $targetPhone = $application->guardian_phone ?: $application->student_phone;
        if (! empty($targetPhone)) {
            try {
                $sms = app(SmsChannelInterface::class);
                $inst = current_institution();
                $instName = $inst !== null ? $inst->name : 'EduPortal';
                $sms->send($targetPhone, __(':inst: Your admission application (:app) for :student has been approved by the lecturer.', [
                    'inst' => $instName,
                    'app' => $application->application_number,
                    'student' => $application->student_full_name,
                ]));
            } catch (\Throwable) {
                // Graceful fallback if SMS channel is unconfigured or fails
            }
        }

        audit(
            'application.lecturer_approved',
            "Lecturer approved application {$application->application_number} for {$application->student_full_name} ({$application->schoolClass?->title})",
            $application,
            [
                'application_id' => $application->id,
                'application_number' => $application->application_number,
                'class_id' => $application->class_id,
                'decided_by' => auth()->id(),
                'notes' => $notes,
            ]
        );

        $this->closeApproveModal();
        if ($this->showDetailModal) {
            $this->closeDetailModal();
        }

        session()->flash('success', __('Application :num has been approved and forwarded to administration for registration.', [
            'num' => $application->application_number,
        ]));
    }

    public function openRejectModal(int $id): void
    {
        $application = $this->getApplicationForUser($id);
        $this->selectedApplicationId = $application->id;
        $this->rejectionReason = '';
        $this->showRejectModal = true;
    }

    public function closeRejectModal(): void
    {
        $this->showRejectModal = false;
        $this->rejectionReason = '';
        $this->resetValidation();
    }

    public function reject(?int $id = null): void
    {
        $this->validate([
            'rejectionReason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $targetId = $id ?? $this->selectedApplicationId;
        if (! $targetId) {
            return;
        }

        $application = $this->getApplicationForUser($targetId);
        $reason = trim($this->rejectionReason);

        $application->update([
            'status' => ApplicationStatus::Rejected,
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_reason' => $reason,
        ]);

        $notification = new ApplicationRejectedNotification($application, $reason);

        if ($application->user !== null) {
            $application->user->notify($notification);
        }

        $targetEmail = $application->guardian_email ?: $application->student_email;
        if ($targetEmail) {
            Notification::route('mail', $targetEmail)->notify($notification);
        }

        $targetPhone = $application->guardian_phone ?: $application->student_phone;
        if (! empty($targetPhone)) {
            try {
                $sms = app(SmsChannelInterface::class);
                $inst = current_institution();
                $instName = $inst !== null ? $inst->name : 'EduPortal';
                $sms->send($targetPhone, __(':inst: Update on application (:app): Lecturer review was not approved. Reason: :reason', [
                    'inst' => $instName,
                    'app' => $application->application_number,
                    'reason' => $reason,
                ]));
            } catch (\Throwable) {
                // Graceful fallback if SMS channel is unconfigured or fails
            }
        }

        audit(
            'application.rejected',
            "Lecturer rejected application {$application->application_number} for {$application->student_full_name}. Reason: {$reason}",
            $application,
            [
                'application_id' => $application->id,
                'application_number' => $application->application_number,
                'class_id' => $application->class_id,
                'decided_by' => auth()->id(),
                'reason' => $reason,
            ]
        );

        $this->closeRejectModal();
        if ($this->showDetailModal) {
            $this->closeDetailModal();
        }

        session()->flash('success', __('Application :num has been rejected and the applicant has been notified.', [
            'num' => $application->application_number,
        ]));
    }

    public function render(): View
    {
        $institutionId = current_institution_id() ?? 1;
        $user = auth()->user();
        $isStaffAdmin = $user !== null && ($user->hasRole('admin') || $user->hasRole('super_admin'));

        // Available classes for filtering dropdown
        $classesQuery = SchoolClass::where('institution_id', $institutionId);
        if (! $isStaffAdmin) {
            $classesQuery->where('teacher_id', $user?->id);
        }
        $accessibleClasses = $classesQuery->orderBy('title')->get(['id', 'title']);
        $accessibleClassIds = $accessibleClasses->pluck('id')->all();

        // Base applications query scoped to accessible classes
        $baseApplicationsQuery = Application::where('institution_id', $institutionId);
        if (! $isStaffAdmin) {
            $baseApplicationsQuery->whereIn('class_id', $accessibleClassIds);
        }

        // Metrics counts
        $pendingCount = (clone $baseApplicationsQuery)->where('status', ApplicationStatus::Applied->value)->count();
        $approvedCount = (clone $baseApplicationsQuery)->where('status', ApplicationStatus::LecturerApproved->value)->count();
        $rejectedCount = (clone $baseApplicationsQuery)->where('status', ApplicationStatus::Rejected->value)->count();
        $registeredCount = (clone $baseApplicationsQuery)->where('status', ApplicationStatus::Registered->value)->count();
        $totalCount = (clone $baseApplicationsQuery)->count();

        // Filtered listing query
        $applicationsQuery = clone $baseApplicationsQuery;

        if ($this->statusFilter !== 'all') {
            $applicationsQuery->where('status', $this->statusFilter);
        }

        if ($this->classFilter) {
            $applicationsQuery->where('class_id', $this->classFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $applicationsQuery->where(function (Builder $q) use ($term) {
                $q->where('application_number', 'like', $term)
                    ->orWhere('student_first_name', 'like', $term)
                    ->orWhere('student_last_name', 'like', $term)
                    ->orWhere('guardian_name', 'like', $term)
                    ->orWhere('guardian_phone', 'like', $term)
                    ->orWhere('guardian_email', 'like', $term)
                    ->orWhere('student_phone', 'like', $term)
                    ->orWhere('student_email', 'like', $term);
            });
        }

        $applications = $applicationsQuery
            ->with(['schoolClass', 'decidedBy'])
            ->latest()
            ->paginate(15);

        $selectedApplication = null;
        if ($this->selectedApplicationId) {
            $selectedApplication = Application::where('institution_id', $institutionId)
                ->where('id', $this->selectedApplicationId)
                ->with(['schoolClass', 'decidedBy', 'student'])
                ->first();
        }

        return view('livewire.teacher.lecturer-application-queue', [
            'applications' => $applications,
            'accessibleClasses' => $accessibleClasses,
            'selectedApplication' => $selectedApplication,
            'pendingCount' => $pendingCount,
            'approvedCount' => $approvedCount,
            'rejectedCount' => $rejectedCount,
            'registeredCount' => $registeredCount,
            'totalCount' => $totalCount,
        ]);
    }

    protected function getApplicationForUser(int $id): Application
    {
        $institutionId = current_institution_id() ?? 1;
        $user = auth()->user();

        $application = Application::where('institution_id', $institutionId)
            ->where('id', $id)
            ->with(['schoolClass', 'user', 'decidedBy', 'student'])
            ->first();

        if (! $application) {
            abort(404, __('Application not found.'));
        }

        $isStaffAdmin = $user !== null && ($user->hasRole('admin') || $user->hasRole('super_admin'));
        if (! $isStaffAdmin) {
            if ($application->schoolClass === null || $application->schoolClass->teacher_id !== $user?->id) {
                abort(403, __('You are not authorized to review applications for this class.'));
            }
        }

        return $application;
    }
}
