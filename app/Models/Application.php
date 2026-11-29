<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $class_id
 * @property int|null $student_id
 * @property int|null $user_id
 * @property string $application_number
 * @property ApplicationStatus $status
 * @property string $student_first_name
 * @property string $student_last_name
 * @property string|null $student_email
 * @property string|null $student_phone
 * @property Carbon|null $student_dob
 * @property string|null $student_gender
 * @property string|null $student_address
 * @property string|null $previous_school
 * @property string $guardian_name
 * @property string $guardian_relationship
 * @property string $guardian_phone
 * @property string|null $guardian_email
 * @property string|null $guardian_address
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $medical_notes
 * @property string|null $notes
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read SchoolClass|null $schoolClass
 * @property-read Student|null $student
 * @property-read User|null $user
 * @property-read User|null $decidedBy
 * @property-read string $student_full_name
 */
class Application extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'class_id',
        'student_id',
        'user_id',
        'application_number',
        'status',
        'student_first_name',
        'student_last_name',
        'student_email',
        'student_phone',
        'student_dob',
        'student_gender',
        'student_address',
        'previous_school',
        'guardian_name',
        'guardian_relationship',
        'guardian_phone',
        'guardian_email',
        'guardian_address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'medical_notes',
        'notes',
        'decided_by',
        'decided_at',
        'decision_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'student_dob' => 'date',
            'decided_at' => 'datetime',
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
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isApplied(): bool
    {
        return $this->status === ApplicationStatus::Applied;
    }

    public function isLecturerApproved(): bool
    {
        return $this->status === ApplicationStatus::LecturerApproved;
    }

    public function isRejected(): bool
    {
        return $this->status === ApplicationStatus::Rejected;
    }

    public function isRegistered(): bool
    {
        return $this->status === ApplicationStatus::Registered;
    }

    public function getStudentFullNameAttribute(): string
    {
        return trim("{$this->student_first_name} {$this->student_last_name}");
    }

    /**
     * Generate an institution-unique application number (e.g. APP-202611-0001).
     */
    public static function generateApplicationNumber(int $institutionId): string
    {
        $prefix = 'APP-'.date('Ym').'-';
        $count = static::withTrashed()
            ->where('institution_id', $institutionId)
            ->where('application_number', 'like', $prefix.'%')
            ->count();

        $number = $prefix.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        // Ensure uniqueness
        while (static::withTrashed()->where('institution_id', $institutionId)->where('application_number', $number)->exists()) {
            $count++;
            $number = $prefix.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        }

        return $number;
    }
}
