<?php

declare(strict_types=1);

namespace App\Livewire\Finance;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\RoleName;
use App\Models\Discount;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\DiscountService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class DiscountManager extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = 'all';

    public string $scopeFilter = 'all';

    public string $activeFilter = 'active';

    // Grant Modal State
    public bool $showGrantModal = false;

    public ?int $grantStudentId = null;

    public ?int $grantClassId = null;

    public string $grantCategory = 'sibling';

    public string $grantType = 'percent';

    public string $grantValue = '10.00';

    public string $grantStartsOn = '';

    public string $grantEndsOn = '';

    public string $grantReason = '';

    /** @var array<int, int> */
    public array $selectedSiblingIds = [];

    // Edit Modal State
    public bool $showEditModal = false;

    public ?int $editingDiscountId = null;

    public ?int $editClassId = null;

    public string $editCategory = 'custom';

    public string $editType = 'percent';

    public string $editValue = '10.00';

    public string $editStartsOn = '';

    public string $editEndsOn = '';

    public string $editReason = '';

    public bool $editIsActive = true;

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403, __('Discounts management is restricted to cashiers and administrators.'));
        }

        $this->grantStartsOn = now()->startOfMonth()->toDateString();

        if (request()->filled('student')) {
            $studentId = (int) request()->query('student');
            $institutionId = $this->resolveInstitutionId();
            if (Student::withoutGlobalScope(InstitutionScope::class)->where('institution_id', $institutionId)->where('id', $studentId)->exists()) {
                $this->openGrantModal($studentId);
            }
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedScopeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedActiveFilter(): void
    {
        $this->resetPage();
    }

    public function updatedGrantCategory(string $value): void
    {
        if ($value === DiscountCategory::HalfFee->value) {
            $this->grantType = DiscountType::Percent->value;
            $this->grantValue = '50.00';
        } elseif ($value === DiscountCategory::Sibling->value && ($this->grantValue === '' || $this->grantValue === '50.00')) {
            $this->grantType = DiscountType::Percent->value;
            $this->grantValue = '10.00';
        }
    }

    public function updatedGrantStudentId(): void
    {
        $this->selectedSiblingIds = [];
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->categoryFilter = 'all';
        $this->scopeFilter = 'all';
        $this->activeFilter = 'active';
        $this->resetPage();
    }

    public function openGrantModal(?int $studentId = null): void
    {
        $this->authorize('create', Discount::class);

        $this->grantStudentId = $studentId;
        $this->grantClassId = null;
        $this->grantCategory = DiscountCategory::Sibling->value;
        $this->grantType = DiscountType::Percent->value;
        $this->grantValue = '10.00';
        $this->grantStartsOn = now()->startOfMonth()->toDateString();
        $this->grantEndsOn = '';
        $this->grantReason = '';
        $this->selectedSiblingIds = [];
        $this->resetValidation();
        $this->showGrantModal = true;
    }

    public function closeGrantModal(): void
    {
        $this->showGrantModal = false;
        $this->resetValidation();
    }

    public function confirmGrant(DiscountService $discountService): void
    {
        $this->authorize('create', Discount::class);

        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $maxValRule = $this->grantType === DiscountType::Percent->value ? 'max:100' : 'max:1000000';

        $this->validate([
            'grantStudentId' => ['required', 'integer'],
            'grantClassId' => ['nullable', 'integer'],
            'grantCategory' => ['required', 'in:sibling,half_fee,merit,financial_aid,custom'],
            'grantType' => ['required', 'in:percent,fixed'],
            'grantValue' => ['required', 'numeric', 'gt:0', $maxValRule],
            'grantStartsOn' => ['required', 'date'],
            'grantEndsOn' => ['nullable', 'date', 'after_or_equal:grantStartsOn'],
            'grantReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'grantReason.required' => __('A written reason is required when granting a discount.'),
        ]);

        $institutionId = $this->resolveInstitutionId();
        $student = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->findOrFail($this->grantStudentId);

        $data = [
            'category' => $this->grantCategory,
            'type' => $this->grantType,
            'value' => $this->grantValue,
            'class_id' => $this->grantClassId ?: null,
            'starts_on' => $this->grantStartsOn,
            'ends_on' => $this->grantEndsOn !== '' ? $this->grantEndsOn : null,
            'reason' => $this->grantReason,
        ];

        try {
            if ($this->grantCategory === DiscountCategory::Sibling->value && ! empty($this->selectedSiblingIds)) {
                $siblingIds = array_map('intval', $this->selectedSiblingIds);
                $granted = $discountService->grantWithSiblings($student, $siblingIds, $data, $user);

                session()->flash('success', __('Granted sibling discount to :count student(s) successfully.', [
                    'count' => $granted->count(),
                ]));
            } else {
                $discount = $discountService->grant($student, $data, $user);

                session()->flash('success', __('Granted :category (:value) to :student.', [
                    'category' => $discount->category->label(),
                    'value' => $discount->type === DiscountType::Percent
                        ? number_format((float) $discount->value, 1).'%'
                        : number_format((float) $discount->value, 2),
                    'student' => $student->full_name,
                ]));
            }

            $this->closeGrantModal();
        } catch (InvalidArgumentException $e) {
            $this->addError('grantModal', $e->getMessage());
        }
    }

    public function openEditModal(int $discountId): void
    {
        $discount = $this->findScopedDiscount($discountId);
        $this->authorize('update', $discount);

        $this->editingDiscountId = $discount->id;
        $this->editClassId = $discount->class_id;
        $this->editCategory = $discount->category->value;
        $this->editType = $discount->type->value;
        $this->editValue = number_format((float) $discount->value, 2, '.', '');
        $this->editStartsOn = $discount->starts_on->toDateString();
        $this->editEndsOn = $discount->ends_on !== null ? $discount->ends_on->toDateString() : '';
        $this->editReason = $discount->reason;
        $this->editIsActive = (bool) $discount->is_active;
        $this->resetValidation();
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingDiscountId = null;
        $this->resetValidation();
    }

    public function confirmEdit(DiscountService $discountService): void
    {
        if ($this->editingDiscountId === null) {
            return;
        }

        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $discount = $this->findScopedDiscount($this->editingDiscountId);
        $this->authorize('update', $discount);

        $maxValRule = $this->editType === DiscountType::Percent->value ? 'max:100' : 'max:1000000';

        $this->validate([
            'editClassId' => ['nullable', 'integer'],
            'editCategory' => ['required', 'in:sibling,half_fee,merit,financial_aid,custom'],
            'editType' => ['required', 'in:percent,fixed'],
            'editValue' => ['required', 'numeric', 'gt:0', $maxValRule],
            'editStartsOn' => ['required', 'date'],
            'editEndsOn' => ['nullable', 'date', 'after_or_equal:editStartsOn'],
            'editReason' => ['required', 'string', 'min:3', 'max:500'],
            'editIsActive' => ['boolean'],
        ]);

        try {
            $discountService->update($discount, [
                'class_id' => $this->editClassId ?: null,
                'category' => $this->editCategory,
                'type' => $this->editType,
                'value' => $this->editValue,
                'starts_on' => $this->editStartsOn,
                'ends_on' => $this->editEndsOn !== '' ? $this->editEndsOn : null,
                'reason' => $this->editReason,
                'is_active' => $this->editIsActive,
            ], $user);

            $this->closeEditModal();
            session()->flash('success', __('Discount record updated cleanly.'));
        } catch (InvalidArgumentException $e) {
            $this->addError('editModal', $e->getMessage());
        }
    }

    public function toggleActive(int $discountId, DiscountService $discountService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $discount = $this->findScopedDiscount($discountId);
        $this->authorize('update', $discount);

        $updated = $discountService->setActiveState($discount, ! $discount->is_active, $user);

        session()->flash('success', $updated->is_active
            ? __('Discount has been reactivated.')
            : __('Discount has been deactivated.'));
    }

    public function deleteDiscount(int $discountId, DiscountService $discountService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $discount = $this->findScopedDiscount($discountId);
        $this->authorize('delete', $discount);

        $discountService->delete($discount, $user);
        session()->flash('success', __('Discount record deleted.'));
    }

    public function render(DiscountService $discountService): View
    {
        $institutionId = $this->resolveInstitutionId();

        $baseScope = Discount::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId);

        $activeCount = (clone $baseScope)->where('is_active', true)->count();
        $siblingCount = (clone $baseScope)->where('is_active', true)->where('category', DiscountCategory::Sibling->value)->count();
        $halfFeeCount = (clone $baseScope)->where('is_active', true)->where(function (Builder $q): void {
            $q->where('category', DiscountCategory::HalfFee->value)
                ->orWhere(function (Builder $sub): void {
                    $sub->where('type', DiscountType::Percent->value)->where('value', 50);
                });
        })->count();
        $studentsBenefitingCount = (clone $baseScope)->where('is_active', true)->distinct('student_id')->count('student_id');

        $discounts = Discount::withoutGlobalScope(InstitutionScope::class)
            ->with(['student', 'schoolClass', 'grantedBy'])
            ->where('institution_id', $institutionId)
            ->when($this->categoryFilter !== 'all', fn (Builder $q) => $q->where('category', $this->categoryFilter))
            ->when($this->activeFilter === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->activeFilter === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($this->scopeFilter === 'global', fn (Builder $q) => $q->whereNull('class_id'))
            ->when(is_numeric($this->scopeFilter), fn (Builder $q) => $q->where('class_id', (int) $this->scopeFilter))
            ->when($this->search !== '', function (Builder $q): void {
                $clean = trim($this->search);
                $tokens = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);
                $q->where(function (Builder $outer) use ($clean, $tokens): void {
                    $outer->where('reason', 'like', '%'.$clean.'%');

                    if ($tokens !== false && ! empty($tokens)) {
                        $outer->orWhereHas('student', function (Builder $sq) use ($tokens): void {
                            foreach ($tokens as $token) {
                                $t = '%'.$token.'%';
                                $sq->where(function (Builder $sub) use ($t): void {
                                    $sub->where('first_name', 'like', $t)
                                        ->orWhere('last_name', 'like', $t)
                                        ->orWhere('student_code', 'like', $t);
                                });
                            }
                        });
                    }
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate(15);

        $students = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('title')
            ->get();

        /** @var Collection<int, Student> $detectedSiblings */
        $detectedSiblings = new Collection;
        if ($this->showGrantModal && $this->grantStudentId !== null) {
            $selectedStudent = $students->firstWhere('id', $this->grantStudentId);
            if ($selectedStudent !== null) {
                $detectedSiblings = $discountService->findSiblingsForStudent($selectedStudent);
            }
        }

        return view('livewire.finance.discount-manager', [
            'discounts' => $discounts,
            'students' => $students,
            'classes' => $classes,
            'detectedSiblings' => $detectedSiblings,
            'categories' => DiscountCategory::cases(),
            'types' => DiscountType::cases(),
            'metrics' => [
                'active' => $activeCount,
                'sibling' => $siblingCount,
                'half_fee' => $halfFeeCount,
                'students' => $studentsBenefitingCount,
            ],
        ]);
    }

    private function findScopedDiscount(int $discountId): Discount
    {
        $institutionId = $this->resolveInstitutionId();

        return Discount::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->findOrFail($discountId);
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
}
