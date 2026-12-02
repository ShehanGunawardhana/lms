<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $student_id
 * @property int|null $class_id
 * @property DiscountType $type
 * @property DiscountCategory $category
 * @property float|string $value
 * @property string $reason
 * @property int $granted_by
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read Student|null $student
 * @property-read SchoolClass|null $schoolClass
 * @property-read User|null $grantedBy
 *
 * @method static Builder<static> activeForMonth(Carbon $monthStart)
 */
class Discount extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'student_id',
        'class_id',
        'type',
        'category',
        'value',
        'reason',
        'granted_by',
        'starts_on',
        'ends_on',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'category' => DiscountCategory::class,
            'value' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /**
     * Scope active discounts covering any portion of the given billing month.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActiveForMonth(Builder $query, Carbon $monthStart): void
    {
        $firstDay = $monthStart->copy()->startOfMonth()->toDateString();
        $lastDay = $monthStart->copy()->endOfMonth()->toDateString();

        $query->where('is_active', true)
            ->whereDate('starts_on', '<=', $lastDay)
            ->where(function (Builder $q) use ($firstDay): void {
                $q->whereNull('ends_on')
                    ->orWhereDate('ends_on', '>=', $firstDay);
            });
    }

    public function appliesToClass(?int $classId): bool
    {
        return $this->class_id === null || (int) $this->class_id === (int) $classId;
    }

    public function isActiveForMonth(Carbon $monthStart): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $firstDay = $monthStart->copy()->startOfMonth()->startOfDay();
        $lastDay = $monthStart->copy()->endOfMonth()->endOfDay();

        if ($this->starts_on->startOfDay()->isAfter($lastDay)) {
            return false;
        }

        if ($this->ends_on !== null && $this->ends_on->endOfDay()->isBefore($firstDay)) {
            return false;
        }

        return true;
    }

    public function isHalfFee(): bool
    {
        return $this->category === DiscountCategory::HalfFee
            || ($this->type === DiscountType::Percent && abs((float) $this->value - 50.0) < 0.01);
    }

    /**
     * Compute the currency reduction given a class fee amount (not exceeding baseAmount).
     */
    public function computeReduction(float $baseAmount): float
    {
        if ($baseAmount <= 0) {
            return 0.0;
        }

        $numericValue = max(0.0, (float) $this->value);

        if ($this->type === DiscountType::Percent) {
            $percent = min(100.0, $numericValue);

            return round($baseAmount * ($percent / 100.0), 2);
        }

        return round(min($baseAmount, $numericValue), 2);
    }
}
