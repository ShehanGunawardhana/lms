<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LiveQuizRunState;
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
 * @property int $quiz_id
 * @property int|null $class_id
 * @property int|null $class_session_id
 * @property int $started_by
 * @property int|null $ended_by
 * @property LiveQuizRunState $state
 * @property string $join_code
 * @property int $duration_seconds
 * @property bool $require_checkin
 * @property int $current_question
 * @property Carbon|null $opened_at
 * @property Carbon|null $started_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $ended_at
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read Quiz|null $quiz
 * @property-read SchoolClass|null $schoolClass
 * @property-read ClassSession|null $classSession
 * @property-read User|null $startedBy
 * @property-read User|null $endedBy
 * @property-read Collection<int, QuizAttempt> $attempts
 */
class LiveQuizRun extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'quiz_id',
        'class_id',
        'class_session_id',
        'started_by',
        'ended_by',
        'state',
        'join_code',
        'duration_seconds',
        'require_checkin',
        'current_question',
        'opened_at',
        'started_at',
        'ends_at',
        'ended_at',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => LiveQuizRunState::class,
            'duration_seconds' => 'integer',
            'require_checkin' => 'boolean',
            'current_question' => 'integer',
            'opened_at' => 'datetime',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
            'settings' => 'array',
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
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'quiz_id');
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * @return BelongsTo<ClassSession, $this>
     */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'live_quiz_run_id');
    }

    public function isLobby(): bool
    {
        return $this->state === LiveQuizRunState::Lobby;
    }

    public function isRunning(): bool
    {
        return $this->state === LiveQuizRunState::Running;
    }

    public function isClosed(): bool
    {
        return $this->state === LiveQuizRunState::Closed;
    }

    public function isActive(): bool
    {
        return $this->state->isActive();
    }

    public function remainingSeconds(?Carbon $now = null): int
    {
        if ($this->isClosed()) {
            return 0;
        }

        if ($this->isLobby()) {
            return max(0, (int) $this->duration_seconds);
        }

        if ($this->ends_at === null) {
            return 0;
        }

        $clock = $now ?? now();
        if ($clock->gte($this->ends_at)) {
            return 0;
        }

        return max(0, (int) $clock->diffInSeconds($this->ends_at));
    }

    public function isExpired(?Carbon $now = null): bool
    {
        if (! $this->isRunning() || $this->ends_at === null) {
            return false;
        }

        return ($now ?? now())->gte($this->ends_at);
    }

    public function broadcastChannelName(): string
    {
        return 'live-quiz.'.$this->id;
    }
}
