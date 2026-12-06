<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $thread_id
 * @property int $sender_id
 * @property string|null $body
 * @property int|null $file_id
 * @property Carbon|null $read_at
 * @property Carbon|null $flagged_at
 * @property int|null $flagged_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read ChatThread|null $thread
 * @property-read User|null $sender
 * @property-read FileAsset|null $fileAsset
 * @property-read User|null $flaggedBy
 * @property-read Collection<int, ChatReport> $reports
 */
class ChatMessage extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'thread_id',
        'sender_id',
        'body',
        'file_id',
        'read_at',
        'flagged_at',
        'flagged_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'flagged_at' => 'datetime',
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
     * @return BelongsTo<ChatThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChatThread::class, 'thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<FileAsset, $this>
     */
    public function fileAsset(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function flaggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_by');
    }

    /**
     * @return HasMany<ChatReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(ChatReport::class, 'message_id');
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function isFlagged(): bool
    {
        return $this->flagged_at !== null;
    }

    public function getAttachmentDownloadUrl(): ?string
    {
        $asset = $this->fileAsset;
        if ($asset === null) {
            return null;
        }

        return URL::temporarySignedRoute('files.download', now()->addMinutes(30), [
            'uuid' => $asset->uuid,
        ]);
    }
}
