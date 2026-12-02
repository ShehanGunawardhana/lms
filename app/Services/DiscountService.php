<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Models\Discount;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DiscountService
{
    /**
     * Find other students within the same institution linked to any of this student's guardians (§7.5 sibling discovery).
     *
     * @return Collection<int, Student>
     */
    public function findSiblingsForStudent(Student $student): Collection
    {
        $guardianIds = $student->guardians()->pluck('guardians.id')->all();
        if (empty($guardianIds)) {
            return new Collection;
        }

        return Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->where('id', '!=', $student->id)
            ->whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardianIds))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Grant a fee discount or half-fee concession to a student (§7.5).
     *
     * @param  array{
     *     category?: string|DiscountCategory,
     *     type?: string|DiscountType,
     *     value?: float|int|string|null,
     *     reason: string,
     *     class_id?: int|null,
     *     starts_on?: string|Carbon|null,
     *     ends_on?: string|Carbon|null,
     *     is_active?: bool
     * }  $data
     */
    public function grant(Student $student, array $data, User $actor): Discount
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $student->institution_id) {
            throw new InvalidArgumentException(__('Cannot grant discounts to students outside your institution.'));
        }

        $category = isset($data['category'])
            ? ($data['category'] instanceof DiscountCategory ? $data['category'] : DiscountCategory::from((string) $data['category']))
            : DiscountCategory::Custom;

        $type = isset($data['type'])
            ? ($data['type'] instanceof DiscountType ? $data['type'] : DiscountType::from((string) $data['type']))
            : DiscountType::Percent;

        $rawValue = $data['value'] ?? $category->defaultPercent();
        $value = $rawValue !== null && $rawValue !== '' ? round((float) $rawValue, 2) : 0.0;

        if ($value <= 0.0) {
            throw new InvalidArgumentException(__('Discount value must be greater than zero.'));
        }

        if ($type === DiscountType::Percent && $value > 100.0) {
            throw new InvalidArgumentException(__('Percentage discount cannot exceed 100%.'));
        }

        $reason = trim((string) $data['reason']);
        if ($reason === '') {
            throw new InvalidArgumentException(__('A written reason is required when granting a fee discount.'));
        }

        $classId = isset($data['class_id']) && $data['class_id'] ? (int) $data['class_id'] : null;
        if ($classId !== null) {
            SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $student->institution_id)
                ->findOrFail($classId);
        }

        $startsOn = isset($data['starts_on']) && $data['starts_on']
            ? Carbon::parse($data['starts_on'])->startOfDay()
            : now()->startOfMonth()->startOfDay();

        $endsOn = isset($data['ends_on']) && $data['ends_on']
            ? Carbon::parse($data['ends_on'])->startOfDay()
            : null;

        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw new InvalidArgumentException(__('End date cannot be earlier than the start date.'));
        }

        $isActive = $data['is_active'] ?? true;

        /** @var Discount $discount */
        $discount = DB::transaction(function () use (
            $student,
            $classId,
            $type,
            $category,
            $value,
            $reason,
            $actor,
            $startsOn,
            $endsOn,
            $isActive,
        ): Discount {
            $created = Discount::create([
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'class_id' => $classId,
                'type' => $type,
                'category' => $category,
                'value' => $value,
                'reason' => $reason,
                'granted_by' => $actor->id,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn?->toDateString(),
                'is_active' => $isActive,
            ]);

            audit(
                'discount.granted',
                "Granted {$category->label()} ({$type->value}: {$value}) to {$student->full_name} ({$student->student_code}): {$reason}",
                $created,
                [
                    'student_id' => $student->id,
                    'class_id' => $classId,
                    'category' => $category->value,
                    'type' => $type->value,
                    'value' => $value,
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn?->toDateString(),
                    'reason' => $reason,
                ],
                $actor,
            );

            return $created;
        });

        return $discount;
    }

    /**
     * Grant the same sibling discount configuration across a student and selected guardian-linked siblings.
     *
     * @param  array<int, int>  $siblingIds
     * @param  array{
     *     category?: string|DiscountCategory,
     *     type?: string|DiscountType,
     *     value?: float|int|string|null,
     *     reason: string,
     *     class_id?: int|null,
     *     starts_on?: string|Carbon|null,
     *     ends_on?: string|Carbon|null
     * }  $data
     * @return Collection<int, Discount>
     */
    public function grantWithSiblings(Student $primaryStudent, array $siblingIds, array $data, User $actor): Collection
    {
        $validSiblings = $this->findSiblingsForStudent($primaryStudent)
            ->whereIn('id', $siblingIds)
            ->values();

        return DB::transaction(function () use ($primaryStudent, $validSiblings, $data, $actor): Collection {
            $created = new Collection;
            $created->push($this->grant($primaryStudent, $data, $actor));

            foreach ($validSiblings as $sibling) {
                $created->push($this->grant($sibling, $data, $actor));
            }

            return $created;
        });
    }

    /**
     * Update an existing discount's scope, rate, validity window, or active state (§7.5).
     *
     * @param  array{
     *     category?: string|DiscountCategory,
     *     type?: string|DiscountType,
     *     value?: float|int|string,
     *     reason?: string,
     *     class_id?: int|null,
     *     starts_on?: string|Carbon|null,
     *     ends_on?: string|Carbon|null,
     *     is_active?: bool
     * }  $data
     */
    public function update(Discount $discount, array $data, User $actor): Discount
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $discount->institution_id) {
            throw new InvalidArgumentException(__('Cannot modify discounts outside your institution.'));
        }

        $category = isset($data['category'])
            ? ($data['category'] instanceof DiscountCategory ? $data['category'] : DiscountCategory::from((string) $data['category']))
            : $discount->category;

        $type = isset($data['type'])
            ? ($data['type'] instanceof DiscountType ? $data['type'] : DiscountType::from((string) $data['type']))
            : $discount->type;

        $value = isset($data['value']) ? round((float) $data['value'], 2) : round((float) $discount->value, 2);

        if ($value <= 0.0) {
            throw new InvalidArgumentException(__('Discount value must be greater than zero.'));
        }

        if ($type === DiscountType::Percent && $value > 100.0) {
            throw new InvalidArgumentException(__('Percentage discount cannot exceed 100%.'));
        }

        $reason = isset($data['reason']) ? trim((string) $data['reason']) : $discount->reason;
        if ($reason === '') {
            throw new InvalidArgumentException(__('A written reason is required when updating a fee discount.'));
        }

        $classId = array_key_exists('class_id', $data)
            ? ($data['class_id'] ? (int) $data['class_id'] : null)
            : $discount->class_id;

        if ($classId !== null) {
            SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $discount->institution_id)
                ->findOrFail($classId);
        }

        $startsOn = array_key_exists('starts_on', $data) && $data['starts_on']
            ? Carbon::parse($data['starts_on'])->startOfDay()
            : $discount->starts_on->copy()->startOfDay();

        $endsOn = array_key_exists('ends_on', $data)
            ? ($data['ends_on'] ? Carbon::parse($data['ends_on'])->startOfDay() : null)
            : $discount->ends_on?->copy()->startOfDay();

        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw new InvalidArgumentException(__('End date cannot be earlier than the start date.'));
        }

        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $discount->is_active;

        $discount->update([
            'category' => $category,
            'type' => $type,
            'value' => $value,
            'reason' => $reason,
            'class_id' => $classId,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn?->toDateString(),
            'is_active' => $isActive,
        ]);

        audit(
            'discount.updated',
            "Updated discount #{$discount->id} ({$category->label()} - {$type->value}: {$value})",
            $discount,
            [
                'category' => $category->value,
                'type' => $type->value,
                'value' => $value,
                'class_id' => $classId,
                'is_active' => $isActive,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn?->toDateString(),
            ],
            $actor,
        );

        return $discount->fresh() ?? $discount;
    }

    public function setActiveState(Discount $discount, bool $isActive, User $actor, ?string $note = null): Discount
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $discount->institution_id) {
            throw new InvalidArgumentException(__('Cannot modify discounts outside your institution.'));
        }

        $discount->update(['is_active' => $isActive]);

        $event = $isActive ? 'discount.reactivated' : 'discount.deactivated';
        $actionLabel = $isActive ? 'Reactivated' : 'Deactivated';

        audit(
            $event,
            "{$actionLabel} discount #{$discount->id}".($note ? ": {$note}" : ''),
            $discount,
            [
                'student_id' => $discount->student_id,
                'is_active' => $isActive,
                'note' => $note,
            ],
            $actor,
        );

        return $discount->fresh() ?? $discount;
    }

    public function delete(Discount $discount, User $actor): void
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $discount->institution_id) {
            throw new InvalidArgumentException(__('Cannot delete discounts outside your institution.'));
        }

        audit(
            'discount.deleted',
            "Deleted discount #{$discount->id} for Student #{$discount->student_id}",
            $discount,
            [
                'student_id' => $discount->student_id,
                'category' => $discount->category->value,
                'value' => (float) $discount->value,
            ],
            $actor,
        );

        $discount->delete();
    }
}
