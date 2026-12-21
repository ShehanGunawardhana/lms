<?php

namespace App\Models;

use App\Enums\ClassKind;
use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'name',
        'email',
        'phone',
        'password',
        'status',
        'locale',
        'email_verified_at',
        'phone_verified_at',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isInvited(): bool
    {
        return $this->status === 'invited';
    }

    public function isApproved(): bool
    {
        return $this->status === 'active';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isDeactivated(): bool
    {
        return $this->status === 'deactivated';
    }

    /**
     * @return HasMany<UserInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    /**
     * @return HasOne<TeacherProfile, $this>
     */
    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    /**
     * @return HasOne<ParentProfile, $this>
     */
    public function parentProfile(): HasOne
    {
        return $this->hasOne(ParentProfile::class);
    }

    /**
     * @return HasOne<Guardian, $this>
     */
    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * @return HasMany<SchoolClass, $this>
     */
    public function taughtClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'teacher_id');
    }

    public function teachesNurseryClasses(): bool
    {
        return $this->taughtClasses()
            ->where('kind', ClassKind::NurseryGroup->value)
            ->exists();
    }

    public function teachesInstituteClasses(): bool
    {
        return $this->taughtClasses()
            ->where('kind', ClassKind::InstituteClass->value)
            ->exists();
    }

    public function isNurseryOnlyTeacher(): bool
    {
        return $this->hasRole(RoleName::Teacher->value)
            && ! $this->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])
            && $this->teachesNurseryClasses()
            && ! $this->teachesInstituteClasses();
    }

    public function isInstituteOnlyTeacher(): bool
    {
        return $this->hasRole(RoleName::Teacher->value)
            && ! $this->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])
            && $this->teachesInstituteClasses()
            && ! $this->teachesNurseryClasses();
    }

    /**
     * @return HasMany<NotificationPreference, $this>
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /**
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'user_id');
    }

    /**
     * Determine if the user has opted in (or defaults in) to a notification event on a channel.
     */
    public function wantsNotification(string $eventType, string $channel): bool
    {
        $pref = $this->notificationPreferences()
            ->where('event_type', $eventType)
            ->where('channel', $channel)
            ->first();

        if ($pref !== null) {
            return (bool) $pref->is_enabled;
        }

        // Default to true for standard channels unless configured otherwise
        return true;
    }

    /**
     * Save or update a notification preference for the user.
     */
    public function setNotificationPreference(string $eventType, string $channel, bool $enabled): void
    {
        $this->notificationPreferences()->updateOrCreate(
            [
                'event_type' => $eventType,
                'channel' => $channel,
            ],
            [
                'institution_id' => $this->institution_id ?? 1,
                'is_enabled' => $enabled,
            ]
        );
    }
}
