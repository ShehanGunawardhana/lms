<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChatThreadStatus;
use App\Support\Scopes\InstitutionScope;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $class_id
 * @property int $student_id
 * @property int $teacher_id
 * @property int|null $guardian_user_id
 * @property string $thread_key
 * @property ChatThreadStatus $status
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read SchoolClass|null $schoolClass
 * @property-read Student|null $student
 * @property-read User|null $teacher
 * @property-read User|null $guardian
 * @property-read Collection<int, ChatMessage> $messages
 * @property-read ChatMessage|null $latestMessage
 */
class ChatThread extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'class_id',
        'student_id',
        'teacher_id',
        'guardian_user_id',
        'thread_key',
        'status',
        'last_message_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChatThreadStatus::class,
            'last_message_at' => 'datetime',
        ];
    }

    public static function buildThreadKey(
        int $institutionId,
        int $classId,
        int $studentId,
        int $teacherId,
        ?int $guardianUserId = null,
    ): string {
        return sprintf('%d:%d:%d:%d:%d', $institutionId, $classId, $studentId, $teacherId, $guardianUserId ?? 0);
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
        return $this->belongsTo(Student::class, 'student_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'thread_id')->orderBy('id');
    }

    /**
     * @return HasOne<ChatMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class, 'thread_id')->latestOfMany();
    }

    public function isParentThread(): bool
    {
        return $this->guardian_user_id !== null;
    }

    public function isStudentThread(): bool
    {
        return $this->guardian_user_id === null;
    }

    public function isActive(): bool
    {
        return $this->status === ChatThreadStatus::Active;
    }

    public function isParticipant(User $user): bool
    {
        if ($user->isSuspended() || $user->isDeactivated()) {
            return false;
        }

        if ((int) $user->institution_id !== (int) $this->institution_id) {
            return false;
        }

        if ((int) $user->id === (int) $this->teacher_id) {
            return true;
        }

        if ($this->isParentThread()) {
            return (int) $user->id === (int) $this->guardian_user_id;
        }

        $student = $this->relationLoaded('student')
            ? $this->student
            : $this->student()->withoutGlobalScope(InstitutionScope::class)->first();

        return $student !== null
            && $student->user_id !== null
            && (int) $student->user_id === (int) $user->id;
    }
}
