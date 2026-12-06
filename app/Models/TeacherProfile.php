<?php

namespace App\Models;

use App\Support\Traits\BelongsToInstitution;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $user_id
 * @property string|null $headline
 * @property string|null $bio
 * @property string|null $qualifications
 * @property array<string>|null $subjects
 * @property list<array{title: string, description: string, url: string, type: string}>|null $sample_materials
 * @property array{start?: string, end?: string, days?: list<int>, block_outside_hours?: bool}|null $chat_hours
 * @property int|null $photo_file_id
 * @property string $portfolio_status
 * @property Carbon|null $published_at
 * @property-read User $user
 * @property-read FileAsset|null $photo
 * @property-read Collection<int, SchoolClass> $classes
 */
class TeacherProfile extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'user_id',
        'headline',
        'bio',
        'qualifications',
        'subjects',
        'sample_materials',
        'chat_hours',
        'photo_file_id',
        'portfolio_status',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subjects' => 'array',
            'sample_materials' => 'array',
            'chat_hours' => 'array',
            'published_at' => 'datetime',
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
     * @return BelongsTo<FileAsset, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'photo_file_id');
    }

    /**
     * @return HasMany<SchoolClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'teacher_id', 'user_id');
    }

    public function isPublished(): bool
    {
        return $this->portfolio_status === 'published';
    }

    public function isPending(): bool
    {
        return $this->portfolio_status === 'pending';
    }

    public function isDraft(): bool
    {
        return $this->portfolio_status === 'draft';
    }

    public function isRejected(): bool
    {
        return $this->portfolio_status === 'rejected';
    }
}
