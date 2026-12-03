<?php

namespace App\Models;

use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Services\StudentIdGeneratorService;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property string $student_code
 * @property int|null $user_id
 * @property string $first_name
 * @property string $last_name
 * @property Carbon $dob
 * @property string|null $gender
 * @property int|null $photo_file_id
 * @property StudentStatus|string $status
 * @property string|null $status_reason
 * @property Carbon|null $status_changed_at
 * @property int|null $status_changed_by
 * @property Carbon|null $suspended_at
 * @property Carbon|null $left_at
 * @property StudentKind|string $kind
 * @property string|null $medical_notes
 * @property string|null $allergies
 * @property string|null $blood_group
 * @property string|null $emergency_notes
 * @property int|null $registered_by
 * @property Carbon|null $registered_at
 * @property-read User|null $user
 * @property-read User|null $registeredBy
 * @property-read User|null $statusChangedBy
 * @property-read FileAsset|null $photo
 * @property-read Institution|null $institution
 * @property-read Collection<int, Guardian> $guardians
 * @property-read Collection<int, SchoolClass> $classes
 * @property-read Collection<int, Enrollment> $enrollments
 * @property-read Collection<int, EmergencyContact> $emergencyContacts
 * @property-read Collection<int, AuthorizedPickup> $authorizedPickups
 * @property-read Collection<int, FreeCard> $freeCards
 * @property-read Collection<int, FreeCard> $activeFreeCards
 * @property-read Collection<int, Discount> $discounts
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, StudentStatusLog> $statusLogs
 * @property-read string $full_name
 * @property-read int $age_years
 */
class Student extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'student_code',
        'user_id',
        'first_name',
        'last_name',
        'dob',
        'gender',
        'photo_file_id',
        'status',
        'status_reason',
        'status_changed_at',
        'status_changed_by',
        'suspended_at',
        'left_at',
        'kind',
        'medical_notes',
        'allergies',
        'blood_group',
        'emergency_notes',
        'registered_by',
        'registered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'registered_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'suspended_at' => 'datetime',
            'left_at' => 'datetime',
            'status' => StudentStatus::class,
            'kind' => StudentKind::class,
            'medical_notes' => 'encrypted',
            'allergies' => 'encrypted',
        ];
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
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    /**
     * @return HasMany<StudentStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(StudentStatusLog::class)
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class)->latest('scanned_at');
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class)->latest('created_at');
    }

    /**
     * @return BelongsTo<FileAsset, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'photo_file_id');
    }

    /**
     * @return BelongsToMany<Guardian, $this>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot(['relationship', 'is_primary'])
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<SchoolClass, $this>
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'enrollments', 'student_id', 'class_id')
            ->withPivot(['status', 'source', 'enrolled_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return HasMany<ActivitySubmission, $this>
     */
    public function activitySubmissions(): HasMany
    {
        return $this->hasMany(ActivitySubmission::class);
    }

    /**
     * @return HasMany<AssignmentSubmission, $this>
     */
    public function assignmentSubmissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    /**
     * @return HasMany<PrintRecord, $this>
     */
    public function printRecords(): HasMany
    {
        return $this->hasMany(PrintRecord::class, 'student_id');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /**
     * @return HasMany<DeadlineExtension, $this>
     */
    public function deadlineExtensions(): HasMany
    {
        return $this->hasMany(DeadlineExtension::class);
    }

    /**
     * @return HasMany<EmergencyContact, $this>
     */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class)->orderBy('priority')->orderBy('id');
    }

    /**
     * @return HasMany<AuthorizedPickup, $this>
     */
    public function authorizedPickups(): HasMany
    {
        return $this->hasMany(AuthorizedPickup::class)->orderByDesc('is_active')->orderBy('name');
    }

    /**
     * @return HasMany<StudentToken, $this>
     */
    public function tokens(): HasMany
    {
        return $this->hasMany(StudentToken::class)->orderByDesc('version');
    }

    /**
     * @return HasOne<StudentToken, $this>
     */
    public function activeToken(): HasOne
    {
        return $this->hasOne(StudentToken::class)->where('is_active', true)->latestOfMany();
    }

    /**
     * @return HasMany<FreeCard, $this>
     */
    public function freeCards(): HasMany
    {
        return $this->hasMany(FreeCard::class)->latest('starts_on');
    }

    /**
     * @return HasMany<Discount, $this>
     */
    public function discounts(): HasMany
    {
        return $this->hasMany(Discount::class)->latest('starts_on');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('submitted_at');
    }

    /**
     * @return HasMany<FreeCard, $this>
     */
    public function activeFreeCards(): HasMany
    {
        return $this->hasMany(FreeCard::class)->active();
    }

    /**
     * Determine if this student holds an active free card (full or half) that applies to the given class.
     */
    public function hasActiveFreeCard(?int $classId = null): bool
    {
        return $this->getActiveFreeCard($classId) !== null;
    }

    /**
     * Get the highest benefit active free card for this student applying to the given class.
     * Full waiver takes precedence over half concession.
     */
    public function getActiveFreeCard(?int $classId = null): ?FreeCard
    {
        /** @var Collection<int, FreeCard> $activeCards */
        $activeCards = $this->relationLoaded('activeFreeCards')
            ? $this->activeFreeCards
            : $this->activeFreeCards()->get();

        $matchingCards = $activeCards->filter(fn (FreeCard $card) => $card->appliesToClass($classId));

        if ($matchingCards->isEmpty()) {
            return null;
        }

        // Full cards take priority over half cards
        $full = $matchingCards->first(fn (FreeCard $card) => $card->isFull());
        if ($full !== null) {
            return $full;
        }

        return $matchingCards->first();
    }

    public function resolvedStatus(): StudentStatus
    {
        return $this->status instanceof StudentStatus
            ? $this->status
            : StudentStatus::from((string) $this->status);
    }

    public function isRegistered(): bool
    {
        return $this->resolvedStatus() === StudentStatus::Registered;
    }

    public function isActive(): bool
    {
        return $this->resolvedStatus() === StudentStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->resolvedStatus() === StudentStatus::Suspended;
    }

    public function hasLeft(): bool
    {
        return $this->resolvedStatus() === StudentStatus::Left;
    }

    public function canTransitionTo(StudentStatus $target): bool
    {
        return $this->resolvedStatus()->canTransitionTo($target);
    }

    /**
     * Check if a specific teacher or user teaches any class this student is actively enrolled in.
     */
    public function isTaughtBy(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->classes()
            ->wherePivot('status', 'active')
            ->where('school_classes.teacher_id', $userId)
            ->exists();
    }

    /**
     * Check if a specific user is a guardian of this student.
     */
    public function isGuardian(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->guardians()
            ->where('guardians.user_id', $userId)
            ->exists();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getAgeYearsAttribute(): int
    {
        return $this->dob->age;
    }

    public static function generateStudentCode(int $institutionId, string $prefix = 'NUR'): string
    {
        $year = date('Y');
        $random = strtoupper(bin2hex(random_bytes(2)));
        $count = static::withoutGlobalScopes()->where('institution_id', $institutionId)->count() + 1;
        $padded = str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$year}-{$padded}-{$random}";
    }

    /**
     * Generate an institution-unique Institute Student ID format (e.g. INS-26-00001) (§7.3).
     */
    public static function generateInstituteStudentId(int $institutionId, ?string $customFormat = null): string
    {
        return app(StudentIdGeneratorService::class)->generate($institutionId, $customFormat);
    }
}
