<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReprintRequestStatus;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $print_record_id
 * @property int $requested_by
 * @property string $reason
 * @property ReprintRequestStatus $status
 * @property int|null $approved_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_notes
 * @property Carbon|null $used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read PrintRecord|null $printRecord
 * @property-read User|null $requestedBy
 * @property-read User|null $approvedBy
 * @property-read PrintRecord|null $consumedByRecord
 */
class ReprintRequest extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'print_record_id',
        'requested_by',
        'reason',
        'status',
        'approved_by',
        'decided_at',
        'decision_notes',
        'used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReprintRequestStatus::class,
            'decided_at' => 'datetime',
            'used_at' => 'datetime',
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
     * @return BelongsTo<PrintRecord, $this>
     */
    public function printRecord(): BelongsTo
    {
        return $this->belongsTo(PrintRecord::class, 'print_record_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasOne<PrintRecord, $this>
     */
    public function consumedByRecord(): HasOne
    {
        return $this->hasOne(PrintRecord::class, 'reprint_request_id');
    }

    public function isPending(): bool
    {
        return $this->status === ReprintRequestStatus::Pending;
    }

    public function isApproved(): bool
    {
        return $this->status === ReprintRequestStatus::Approved;
    }

    public function isRejected(): bool
    {
        return $this->status === ReprintRequestStatus::Rejected;
    }

    public function isAvailableToUse(): bool
    {
        return $this->isApproved() && $this->used_at === null;
    }
}
