<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $student_id
 * @property int $class_id
 * @property Carbon $month
 * @property float|string $base_amount
 * @property float|string $discount_amount
 * @property float|string $amount
 * @property PaymentStatus $status
 * @property int|null $slip_file_id
 * @property string|null $slip_hash
 * @property string|null $reference_no
 * @property string|null $notes
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $reject_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read Student|null $student
 * @property-read SchoolClass|null $schoolClass
 * @property-read FileAsset|null $slipFile
 * @property-read Receipt|null $receipt
 * @property-read User|null $submittedBy
 * @property-read User|null $reviewedBy
 */
class Payment extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'student_id',
        'class_id',
        'month',
        'base_amount',
        'discount_amount',
        'amount',
        'status',
        'slip_file_id',
        'slip_hash',
        'reference_no',
        'notes',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'reject_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'date',
            'base_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<FileAsset, $this>
     */
    public function slipFile(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'slip_file_id');
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class, 'payment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === PaymentStatus::Pending;
    }

    public function isApproved(): bool
    {
        return $this->status === PaymentStatus::Paid;
    }

    public function isRejected(): bool
    {
        return $this->status === PaymentStatus::Rejected;
    }
}
