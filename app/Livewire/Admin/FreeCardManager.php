<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Models\FreeCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\FreeCardService;
use App\Services\PortalReportsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class FreeCardManager extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    // Filters
    public string $search = '';

    public string $statusFilter = 'active'; // 'active', 'under_review', 'expired', 'revoked', 'all'

    public string $typeFilter = 'all'; // 'all', 'full', 'half'

    public ?int $classFilter = null;

    public bool $onlyReviewDue = false;

    // Grant Modal
    public bool $showGrantModal = false;

    public ?int $selectedStudentId = null;

    public string $studentSearch = '';

    public ?int $grantClassId = null;

    public string $grantType = 'full';

    public string $grantReasonPreset = 'Merit scholarship';

    public string $grantCustomReason = '';

    public string $grantStartsOn = '';

    public string $grantReviewOn = '';

    public string $grantExpiresOn = '';

    public string $grantNotes = '';

    // Renew Modal
    public bool $showRenewModal = false;

    public ?int $renewingCardId = null;

    public string $renewReviewOn = '';

    public string $renewExpiresOn = '';

    public string $renewNotes = '';

    // Revoke Modal
    public bool $showRevokeModal = false;

    public ?int $revokingCardId = null;

    public string $revokeReason = 'Administrative revocation';

    // Edit Modal
    public bool $showEditModal = false;

    public ?int $editingCardId = null;

    public string $editType = 'full';

    public string $editReason = '';

    public ?int $editClassId = null;

    public string $editStartsOn = '';

    public string $editReviewOn = '';

    public string $editExpiresOn = '';

    public string $editNotes = '';

    public function mount(?int $student = null): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            abort(403, __('Unauthorized access to Free Card Management.'));
        }

        $studentId = $student ?? (request()->has('student') ? (int) request()->query('student') : null);
        if ($studentId) {
            $this->openGrantModal($studentId);
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingClassFilter(): void
    {
        $this->resetPage();
    }

    public function toggleReviewDueFilter(): void
    {
        $this->onlyReviewDue = ! $this->onlyReviewDue;
        $this->resetPage();
    }

    public function openGrantModal(?int $studentId = null): void
    {
        $this->resetErrorBag();
        $this->selectedStudentId = $studentId;
        $this->studentSearch = '';
        $this->grantClassId = null;
        $this->grantType = 'full';
        $this->grantReasonPreset = 'Merit scholarship';
        $this->grantCustomReason = '';
        $this->grantStartsOn = now()->format('Y-m-d');
        $this->grantReviewOn = now()->addMonths(6)->format('Y-m-d');
        $this->grantExpiresOn = now()->addYear()->format('Y-m-d');
        $this->grantNotes = '';
        $this->showGrantModal = true;
    }

    public function closeGrantModal(): void
    {
        $this->showGrantModal = false;
        $this->selectedStudentId = null;
        $this->resetErrorBag();
    }

    public function selectStudent(int $studentId): void
    {
        $this->selectedStudentId = $studentId;
    }

    public function confirmGrant(FreeCardService $freeCardService): void
    {
        $this->authorize('create', FreeCard::class);

        $this->validate([
            'selectedStudentId' => ['required', 'integer'],
            'grantType' => ['required', 'in:full,half'],
            'grantReasonPreset' => ['required', 'string'],
            'grantCustomReason' => ['nullable', 'string', 'max:255'],
            'grantStartsOn' => ['required', 'date'],
            'grantReviewOn' => ['nullable', 'date', 'after_or_equal:grantStartsOn'],
            'grantExpiresOn' => ['nullable', 'date', 'after_or_equal:grantStartsOn'],
            'grantClassId' => ['nullable', 'integer'],
            'grantNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($this->selectedStudentId);

        $finalReason = $this->grantReasonPreset === 'Other / Custom' && trim($this->grantCustomReason) !== ''
            ? trim($this->grantCustomReason)
            : $this->grantReasonPreset;

        /** @var User $currentUser */
        $currentUser = auth()->user();

        $freeCardService->grant($student, [
            'type' => $this->grantType,
            'reason' => $finalReason,
            'class_id' => $this->grantClassId,
            'starts_on' => $this->grantStartsOn,
            'review_on' => $this->grantReviewOn ?: null,
            'expires_on' => $this->grantExpiresOn ?: null,
            'notes' => $this->grantNotes ?: null,
        ], $currentUser);

        session()->flash('success', __('Free card (:type) granted to :student.', [
            'type' => FreeCardType::from($this->grantType)->label(),
            'student' => $student->full_name,
        ]));

        $this->closeGrantModal();
    }

    public function openRenewModal(int $cardId): void
    {
        $this->resetErrorBag();
        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($cardId);

        $this->renewingCardId = $card->id;
        $this->renewReviewOn = now()->addMonths(6)->format('Y-m-d');
        $this->renewExpiresOn = $card->expires_on ? $card->expires_on->format('Y-m-d') : '';
        $this->renewNotes = '';
        $this->showRenewModal = true;
    }

    public function closeRenewModal(): void
    {
        $this->showRenewModal = false;
        $this->renewingCardId = null;
        $this->resetErrorBag();
    }

    public function confirmRenew(FreeCardService $freeCardService): void
    {
        if (! $this->renewingCardId) {
            return;
        }

        $this->validate([
            'renewReviewOn' => ['required', 'date', 'after:today'],
            'renewExpiresOn' => ['nullable', 'date', 'after:renewReviewOn'],
            'renewNotes' => ['nullable', 'string', 'max:500'],
        ]);

        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($this->renewingCardId);

        $this->authorize('renew', $card);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        $freeCardService->renew(
            $card,
            Carbon::parse($this->renewReviewOn),
            $this->renewExpiresOn ? Carbon::parse($this->renewExpiresOn) : null,
            $currentUser,
            $this->renewNotes ?: null
        );

        session()->flash('success', __('Free card for :student renewed with new review date (:date).', [
            'student' => $card->student?->full_name,
            'date' => $this->renewReviewOn,
        ]));

        $this->closeRenewModal();
    }

    public function openRevokeModal(int $cardId): void
    {
        $this->resetErrorBag();
        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($cardId);

        $this->revokingCardId = $card->id;
        $this->revokeReason = 'Administrative revocation';
        $this->showRevokeModal = true;
    }

    public function closeRevokeModal(): void
    {
        $this->showRevokeModal = false;
        $this->revokingCardId = null;
        $this->resetErrorBag();
    }

    public function confirmRevoke(FreeCardService $freeCardService): void
    {
        if (! $this->revokingCardId) {
            return;
        }

        $this->validate([
            'revokeReason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($this->revokingCardId);

        $this->authorize('revoke', $card);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        $freeCardService->revoke($card, $this->revokeReason, $currentUser);

        session()->flash('success', __('Free card for :student has been revoked. Standard fee gating restored.', [
            'student' => $card->student?->full_name,
        ]));

        $this->closeRevokeModal();
    }

    public function openEditModal(int $cardId): void
    {
        $this->resetErrorBag();
        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($cardId);

        $this->editingCardId = $card->id;
        $this->editType = $card->type->value;
        $this->editReason = $card->reason;
        $this->editClassId = $card->class_id;
        $this->editStartsOn = $card->starts_on->format('Y-m-d');
        $this->editReviewOn = $card->review_on ? $card->review_on->format('Y-m-d') : '';
        $this->editExpiresOn = $card->expires_on ? $card->expires_on->format('Y-m-d') : '';
        $this->editNotes = $card->notes ?? '';
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingCardId = null;
        $this->resetErrorBag();
    }

    public function confirmEdit(FreeCardService $freeCardService): void
    {
        if (! $this->editingCardId) {
            return;
        }

        $this->validate([
            'editType' => ['required', 'in:full,half'],
            'editReason' => ['required', 'string', 'min:3', 'max:255'],
            'editClassId' => ['nullable', 'integer'],
            'editStartsOn' => ['required', 'date'],
            'editReviewOn' => ['nullable', 'date', 'after_or_equal:editStartsOn'],
            'editExpiresOn' => ['nullable', 'date', 'after_or_equal:editStartsOn'],
            'editNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        $institutionId = current_institution_id() ?? 1;
        $card = FreeCard::where('institution_id', $institutionId)->findOrFail($this->editingCardId);

        $this->authorize('update', $card);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        $freeCardService->update($card, [
            'type' => $this->editType,
            'reason' => $this->editReason,
            'class_id' => $this->editClassId,
            'starts_on' => $this->editStartsOn,
            'review_on' => $this->editReviewOn ?: null,
            'expires_on' => $this->editExpiresOn ?: null,
            'notes' => $this->editNotes ?: null,
        ], $currentUser);

        session()->flash('success', __('Free card details updated.'));

        $this->closeEditModal();
    }

    public function exportCsv(PortalReportsService $reports): StreamedResponse
    {
        return $reports->streamCsv(
            $this->buildFilteredReport($reports),
            'free-cards-report',
        );
    }

    public function exportXlsx(PortalReportsService $reports): BinaryFileResponse
    {
        return $reports->downloadXlsx(
            $this->buildFilteredReport($reports),
            'free-cards-report',
        );
    }

    public function exportPdf(PortalReportsService $reports): StreamedResponse
    {
        $institutionId = current_institution_id() ?? 1;

        return $reports->streamPdf(
            $this->buildFilteredReport($reports),
            $institutionId,
            'free-cards-report',
        );
    }

    /**
     * @return array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis: list<array{label: string, value: string|int, color?: string}>,
     *     filters: list<string>
     * }
     */
    private function buildFilteredReport(PortalReportsService $reports): array
    {
        $institutionId = current_institution_id() ?? 1;

        return $reports->buildFreeCardReport(
            institutionId: $institutionId,
            status: $this->statusFilter,
            type: $this->typeFilter,
            classId: $this->classFilter,
            onlyReviewDue: $this->onlyReviewDue,
            search: $this->search !== '' ? $this->search : null,
        );
    }

    public function render(): View
    {
        $institutionId = current_institution_id() ?? 1;

        // Metric Counters
        $activeCardsCount = FreeCard::where('institution_id', $institutionId)
            ->where('status', FreeCardStatus::Active->value)
            ->count();

        $fullWaiversCount = FreeCard::where('institution_id', $institutionId)
            ->where('status', FreeCardStatus::Active->value)
            ->where('type', FreeCardType::Full->value)
            ->count();

        $halfConcessionsCount = FreeCard::where('institution_id', $institutionId)
            ->where('status', FreeCardStatus::Active->value)
            ->where('type', FreeCardType::Half->value)
            ->count();

        $reviewDueCount = FreeCard::where('institution_id', $institutionId)
            ->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
            ->whereNotNull('review_on')
            ->whereDate('review_on', '<=', now()->addDays(14)->toDateString())
            ->count();

        // Cards query
        $query = FreeCard::where('institution_id', $institutionId)
            ->with(['student.photo', 'schoolClass', 'grantedBy']);

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->typeFilter !== 'all') {
            $query->where('type', $this->typeFilter);
        }

        if ($this->classFilter) {
            $query->where('class_id', $this->classFilter);
        }

        if ($this->onlyReviewDue) {
            $query->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
                ->whereNotNull('review_on')
                ->whereDate('review_on', '<=', now()->addDays(14)->toDateString());
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('reason', 'like', $term)
                    ->orWhere('notes', 'like', $term)
                    ->orWhereHas('student', function (Builder $sq) use ($term) {
                        $sq->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('student_code', 'like', $term);
                    });
            });
        }

        $freeCards = $query->latest('starts_on')->paginate(12);

        // Candidate students for grant modal (if searching)
        $candidateStudents = collect();
        if ($this->showGrantModal) {
            $studentQ = Student::where('institution_id', $institutionId)
                ->where('status', '!=', 'left');

            if (trim($this->studentSearch) !== '') {
                $sTerm = '%'.trim($this->studentSearch).'%';
                $studentQ->where(function (Builder $q) use ($sTerm) {
                    $q->where('first_name', 'like', $sTerm)
                        ->orWhere('last_name', 'like', $sTerm)
                        ->orWhere('student_code', 'like', $sTerm);
                });
            }

            $candidateStudents = $studentQ->take(10)->get();
        }

        $classes = SchoolClass::where('institution_id', $institutionId)->orderBy('title')->get();

        $selectedStudent = $this->selectedStudentId
            ? Student::where('institution_id', $institutionId)->with('classes')->find($this->selectedStudentId)
            : null;

        return view('livewire.admin.free-card-manager', [
            'activeCardsCount' => $activeCardsCount,
            'fullWaiversCount' => $fullWaiversCount,
            'halfConcessionsCount' => $halfConcessionsCount,
            'reviewDueCount' => $reviewDueCount,
            'freeCards' => $freeCards,
            'candidateStudents' => $candidateStudents,
            'selectedStudent' => $selectedStudent,
            'classes' => $classes,
        ]);
    }
}
