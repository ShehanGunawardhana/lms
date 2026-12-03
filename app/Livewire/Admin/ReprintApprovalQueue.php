<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\ReprintRequestStatus;
use App\Enums\RoleName;
use App\Models\ReprintRequest;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\PrintService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ReprintApprovalQueue extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url(as: 'status')]
    public string $statusFilter = 'pending'; // 'pending' | 'approved' | 'rejected' | 'all'

    #[Url(as: 'search')]
    public string $search = '';

    public bool $showDecisionModal = false;

    public ?int $decisionRequestId = null;

    public string $decisionMode = 'reject'; // 'approve' | 'reject'

    public string $decisionNotes = '';

    public string $decisionStudentSummary = '';

    public string $decisionMaterialTitle = '';

    public string $decisionRequestReason = '';

    public function mount(): void
    {
        $actor = $this->resolveActor();
        abort_unless(
            $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]),
            403
        );
        $this->authorize('viewAny', ReprintRequest::class);
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->statusFilter = 'pending';
        $this->search = '';
        $this->resetPage();
    }

    public function approveRequest(int $requestId, PrintService $printService): void
    {
        $reprintRequest = $this->findScopedRequestOrFail($requestId);
        $this->authorize('decide', $reprintRequest);

        try {
            $printService->approveReprint($reprintRequest, $this->resolveActor());
            session()->flash('status', __('Approved single-use reprint allowance (1 extra copy).'));
        } catch (InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openDecisionModal(int $requestId, string $mode = 'reject'): void
    {
        $reprintRequest = $this->findScopedRequestOrFail($requestId);
        $this->authorize('decide', $reprintRequest);

        $this->decisionRequestId = $reprintRequest->id;
        $this->decisionMode = $mode === 'approve' ? 'approve' : 'reject';
        $this->decisionNotes = '';
        $this->decisionRequestReason = $reprintRequest->reason;

        $student = $reprintRequest->printRecord?->student;
        $this->decisionStudentSummary = $student !== null
            ? "{$student->full_name} ({$student->student_code})"
            : (string) __('Student');

        $material = $reprintRequest->printRecord?->material;
        $this->decisionMaterialTitle = $material !== null
            ? $material->title
            : (string) __('Material');

        $this->resetValidation();
        $this->showDecisionModal = true;
    }

    public function closeDecisionModal(): void
    {
        $this->showDecisionModal = false;
        $this->decisionRequestId = null;
        $this->decisionMode = 'reject';
        $this->decisionNotes = '';
        $this->decisionStudentSummary = '';
        $this->decisionMaterialTitle = '';
        $this->decisionRequestReason = '';
        $this->resetValidation();
    }

    public function submitDecision(PrintService $printService): void
    {
        if ($this->decisionRequestId === null) {
            return;
        }

        $reprintRequest = $this->findScopedRequestOrFail($this->decisionRequestId);
        $this->authorize('decide', $reprintRequest);

        if ($this->decisionMode === 'reject') {
            $this->validate([
                'decisionNotes' => ['required', 'string', 'min:3', 'max:500'],
            ]);
        } else {
            $this->validate([
                'decisionNotes' => ['nullable', 'string', 'max:500'],
            ]);
        }

        try {
            if ($this->decisionMode === 'approve') {
                $printService->approveReprint($reprintRequest, $this->resolveActor(), $this->decisionNotes);
                $message = __('Approved single-use reprint allowance (1 extra copy).');
            } else {
                $printService->rejectReprint($reprintRequest, $this->resolveActor(), $this->decisionNotes);
                $message = __('Reprint request rejected.');
            }

            $this->closeDecisionModal();
            session()->flash('status', $message);
        } catch (InvalidArgumentException $e) {
            $this->addError('decisionNotes', $e->getMessage());
        }
    }

    /**
     * @return array{pending: int, approved_ready: int, approved_used: int, rejected: int}
     */
    #[Computed]
    public function kpiStats(): array
    {
        $rows = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $this->resolveInstitutionId())
            ->get(['id', 'status', 'used_at']);

        return [
            'pending' => $rows->where('status', ReprintRequestStatus::Pending)->count(),
            'approved_ready' => $rows->where('status', ReprintRequestStatus::Approved)->whereNull('used_at')->count(),
            'approved_used' => $rows->where('status', ReprintRequestStatus::Approved)->whereNotNull('used_at')->count(),
            'rejected' => $rows->where('status', ReprintRequestStatus::Rejected)->count(),
        ];
    }

    public function render(FeeCalculationService $feeCalculationService): View
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $feeCalculationService->resolveInstitutionTimezone($institutionId);

        $query = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'printRecord.student',
                'printRecord.material',
                'printRecord.schoolClass',
                'printRecord.printedBy',
                'requestedBy',
                'approvedBy',
            ])
            ->where('institution_id', $institutionId)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ReprintRequestStatus::Pending->value])
            ->orderByDesc('id');

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('reason', 'like', $term)
                    ->orWhereHas('requestedBy', fn (Builder $rq) => $rq->where('name', 'like', $term))
                    ->orWhereHas('printRecord.student', function (Builder $sq) use ($term): void {
                        $sq->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('student_code', 'like', $term);
                    })
                    ->orWhereHas('printRecord.material', fn (Builder $mq) => $mq->where('title', 'like', $term));
            });
        }

        return view('livewire.admin.reprint-approval-queue', [
            'requests' => $query->paginate(15),
            'institutionTimezone' => $tz,
        ]);
    }

    private function findScopedRequestOrFail(int $requestId): ReprintRequest
    {
        $request = ReprintRequest::withoutGlobalScope(InstitutionScope::class)
            ->with(['printRecord.student', 'printRecord.material', 'printRecord.schoolClass'])
            ->where('institution_id', $this->resolveInstitutionId())
            ->find($requestId);

        abort_if($request === null, 404);

        return $request;
    }

    private function resolveActor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resolveInstitutionId(): int
    {
        $actor = $this->resolveActor();

        return $actor->institution_id !== null
            ? (int) $actor->institution_id
            : (int) (current_institution_id() ?? 1);
    }
}
