<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $material_id
 * @property int $student_id
 * @property int $class_id
 * @property Carbon $month
 * @property int|null $printed_by
 * @property Carbon $printed_at
 * @property int $copies
 * @property int|null $reprint_request_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read LearningMaterial|null $material
 * @property-read Student|null $student
 * @property-read SchoolClass|null $schoolClass
 * @property-read User|null $printedBy
 * @property-read ReprintRequest|null $reprintRequest
 * @property-read Collection<int, ReprintRequest> $reprintRequests
 */
class PrintRecord extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'material_id',
        'student_id',
        'class_id',
        'month',
        'printed_by',
        'printed_at',
        'copies',
        'reprint_request_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'date',
            'printed_at' => 'datetime',
            'copies' => 'integer',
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
     * @return BelongsTo<LearningMaterial, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'material_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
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
    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    /**
     * @return BelongsTo<ReprintRequest, $this>
     */
    public function reprintRequest(): BelongsTo
    {
        return $this->belongsTo(ReprintRequest::class, 'reprint_request_id');
    }

    /**
     * @return HasMany<ReprintRequest, $this>
     */
    public function reprintRequests(): HasMany
    {
        return $this->hasMany(ReprintRequest::class, 'print_record_id');
    }
}
