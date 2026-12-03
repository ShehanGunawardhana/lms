<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $class_id
 * @property int|null $session_id
 * @property string|null $materialable_type
 * @property int|null $materialable_id
 * @property string $title
 * @property string|null $description
 * @property MaterialKind $kind
 * @property int|null $file_id
 * @property int|null $quiz_id
 * @property string|null $url
 * @property string|null $content
 * @property MaterialVisibility $visibility
 * @property bool $is_printable
 * @property bool $is_downloadable
 * @property Carbon $month
 * @property int $sort
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Institution|null $institution
 * @property-read SchoolClass|null $schoolClass
 * @property-read ClassSession|null $session
 * @property-read Model|null $materialable
 * @property-read FileAsset|null $file
 * @property-read Quiz|null $quiz
 * @property-read User|null $createdBy
 */
class LearningMaterial extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'institution_id',
        'class_id',
        'session_id',
        'materialable_type',
        'materialable_id',
        'title',
        'description',
        'kind',
        'file_id',
        'quiz_id',
        'url',
        'content',
        'visibility',
        'is_printable',
        'is_downloadable',
        'month',
        'sort',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MaterialKind::class,
            'visibility' => MaterialVisibility::class,
            'is_printable' => 'boolean',
            'is_downloadable' => 'boolean',
            'month' => 'date',
            'sort' => 'integer',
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
     * @return BelongsTo<ClassSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'session_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function materialable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<FileAsset, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'file_id');
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'quiz_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PrintRecord, $this>
     */
    public function printRecords(): HasMany
    {
        return $this->hasMany(PrintRecord::class, 'material_id');
    }

    public function isPreview(): bool
    {
        return $this->visibility === MaterialVisibility::Preview;
    }

    public function isPaidOnly(): bool
    {
        return $this->visibility === MaterialVisibility::PaidOnly;
    }

    public function isFile(): bool
    {
        return $this->kind === MaterialKind::File;
    }

    public function isLink(): bool
    {
        return $this->kind === MaterialKind::Link;
    }

    public function isNote(): bool
    {
        return $this->kind === MaterialKind::Note;
    }

    public function isPaper(): bool
    {
        return $this->kind === MaterialKind::Paper;
    }

    /**
     * Generate a direct URL to open/attempt the linked online paper, carrying material context.
     */
    public function getPaperUrl(): ?string
    {
        if (! $this->isPaper() || $this->quiz_id === null) {
            return null;
        }

        return route('student.quizzes.show', [
            'quiz' => $this->quiz_id,
            'material' => $this->id,
        ]);
    }

    /**
     * Generate an expiring signed URL to download this material's attached file.
     */
    public function getDownloadUrl(int $expirationMinutes = 60, ?int $studentId = null): string
    {
        $params = ['material' => $this->id];
        if ($studentId !== null) {
            $params['student'] = $studentId;
        }

        return URL::temporarySignedRoute(
            'materials.download',
            now()->addMinutes(max(1, $expirationMinutes)),
            $params
        );
    }

    /**
     * Generate an expiring signed URL to stream this material inline (supporting HTTP Range requests).
     */
    public function getStreamUrl(int $expirationMinutes = 60, ?int $studentId = null): string
    {
        $params = ['material' => $this->id];
        if ($studentId !== null) {
            $params['student'] = $studentId;
        }

        return URL::temporarySignedRoute(
            'materials.stream',
            now()->addMinutes(max(1, $expirationMinutes)),
            $params
        );
    }
}
