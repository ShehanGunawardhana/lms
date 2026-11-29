<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $student_id
 * @property string $token_hash
 * @property string|null $token_encrypted
 * @property string|null $qr_svg
 * @property int $version
 * @property string $prefix
 * @property bool $is_active
 * @property Carbon $issued_at
 * @property int|null $issued_by
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revocation_reason
 * @property Carbon|null $last_scanned_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read Student|null $student
 * @property-read User|null $issuedBy
 * @property-read User|null $revokedBy
 *
 * @method static Builder<static> active()
 */
class StudentToken extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'student_id',
        'token_hash',
        'token_encrypted',
        'qr_svg',
        'version',
        'prefix',
        'is_active',
        'issued_at',
        'issued_by',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
        'last_scanned_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'version' => 'integer',
            'is_active' => 'boolean',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_scanned_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * Scope query to only active tokens.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isActive(): bool
    {
        return $this->is_active && $this->revoked_at === null;
    }

    public function isRevoked(): bool
    {
        return ! $this->is_active || $this->revoked_at !== null;
    }

    public function revoke(string $reason, ?int $revokedById = null): void
    {
        $this->update([
            'is_active' => false,
            'revoked_at' => now(),
            'revoked_by' => $revokedById,
            'revocation_reason' => $reason,
        ]);
    }
}
