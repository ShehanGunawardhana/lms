<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnnouncementScope;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property AnnouncementScope $scope
 * @property int|null $class_id
 * @property int|null $batch_id
 * @property string|null $target_group
 * @property string $title
 * @property string $body
 * @property bool $is_pinned
 * @property Carbon|null $publish_at
 * @property Carbon|null $sent_at
 * @property int $recipients_count
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read SchoolClass|null $schoolClass
 * @property-read Batch|null $batch
 * @property-read User|null $creator
 */
class Announcement extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'scope',
        'class_id',
        'batch_id',
        'target_group',
        'title',
        'body',
        'is_pinned',
        'publish_at',
        'sent_at',
        'recipients_count',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => AnnouncementScope::class,
            'is_pinned' => 'boolean',
            'publish_at' => 'datetime',
            'sent_at' => 'datetime',
            'recipients_count' => 'integer',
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
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPublished(): bool
    {
        return $this->publish_at === null || $this->publish_at->lte(now());
    }

    public function audienceLabel(): string
    {
        return match ($this->scope) {
            AnnouncementScope::Everyone => __('Everyone'),
            AnnouncementScope::ClassTarget => $this->schoolClass !== null
                ? __('Class: :title', ['title' => $this->schoolClass->title])
                : __('Specific Class'),
            AnnouncementScope::Group => $this->batch !== null
                ? __('Group: :name', ['name' => $this->batch->name])
                : __('Group: :name', ['name' => ucfirst((string) ($this->target_group ?? 'group'))]),
        };
    }
}
