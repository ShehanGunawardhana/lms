<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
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
 * @property FreeCardType $type
 * @property string $reason
 * @property int $granted_by
 * @property Carbon $starts_on
 * @property Carbon|null $review_on
 * @property Carbon|null $expires_on
 * @property FreeCardStatus $status
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revocation_reason
 * @property string|null $notes
 * @property Carbon|null $last_reminder_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read Student|null $student
 * @property-read SchoolClass|null $schoolClass
 * @property-read User|null $grantedBy
 * @property-read User|null $revokedBy
 *
 * @method static Builder<static> active()
 * @method static Builder<static> dueForReview(?Carbon $asOf = null)
 * @method static Builder<static> expiringSoon(int $days = 14)
 */
class FreeCard extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'student_id',
        'class_id',
        'type',
        'reason',
        'granted_by',
        'starts_on',
        'review_on',
        'expires_on',
        'status',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
        'notes',
        'last_reminder_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FreeCardType::class,
            'status' => FreeCardStatus::class,
            'starts_on' => 'date',
            'review_on' => 'date',
            'expires_on' => 'date',
            'revoked_at' => 'datetime',
            'last_reminder_sent_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * Scope for currently active free cards.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $today = now()->startOfDay()->toDateString();

        $query->where('status', FreeCardStatus::Active->value)
            ->whereDate('starts_on', '<=', $today)
            ->where(function (Builder $q) use ($today) {
                $q->whereNull('expires_on')
                    ->orWhereDate('expires_on', '>=', $today);
            });
    }

    /**
     * Scope for free cards needing review.
     *
     * @param  Builder<static>  $query
     */
    public function scopeDueForReview(Builder $query, ?Carbon $asOf = null): void
    {
        $date = ($asOf ?? now())->startOfDay()->toDateString();

        $query->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
            ->whereNotNull('review_on')
            ->whereDate('review_on', '<=', $date);
    }

    /**
     * Scope for free cards expiring within a given number of days.
     *
     * @param  Builder<static>  $query
     */
    public function scopeExpiringSoon(Builder $query, int $days = 14): void
    {
        $today = now()->startOfDay()->toDateString();
        $cutoff = now()->addDays($days)->endOfDay()->toDateString();

        $query->where('status', FreeCardStatus::Active->value)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '>=', $today)
            ->whereDate('expires_on', '<=', $cutoff);
    }

    public function isActive(): bool
    {
        if ($this->status !== FreeCardStatus::Active) {
            return false;
        }

        $today = now()->startOfDay();

        if ($this->starts_on->startOfDay()->isAfter($today)) {
            return false;
        }

        if ($this->expires_on !== null && $this->expires_on->startOfDay()->isBefore($today)) {
            return false;
        }

        return true;
    }

    public function isFull(): bool
    {
        return $this->type === FreeCardType::Full;
    }

    public function isHalf(): bool
    {
        return $this->type === FreeCardType::Half;
    }

    public function appliesToClass(?int $classId): bool
    {
        return $this->class_id === null || (int) $this->class_id === (int) $classId;
    }

    public function isDueForReview(): bool
    {
        if ($this->review_on === null) {
            return false;
        }

        return $this->review_on->startOfDay()->lte(now()->startOfDay());
    }

    public function daysUntilReview(): ?int
    {
        if ($this->review_on === null) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->review_on->startOfDay(), false);
    }

    public function isExpiringSoon(int $days = 14): bool
    {
        if ($this->expires_on === null) {
            return false;
        }

        $daysLeft = (int) now()->startOfDay()->diffInDays($this->expires_on->startOfDay(), false);

        return $daysLeft >= 0 && $daysLeft <= $days;
    }
}
