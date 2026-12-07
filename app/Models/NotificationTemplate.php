<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\NotificationTemplateService;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property string $event_type
 * @property string $locale
 * @property string $subject_template
 * @property string $body_template
 * @property string|null $sms_template
 * @property bool $is_active
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read User|null $updatedBy
 */
class NotificationTemplate extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'event_type',
        'locale',
        'subject_template',
        'body_template',
        'sms_template',
        'is_active',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::saved(static function (NotificationTemplate $template): void {
            NotificationTemplateService::flushTemplateCache(
                (int) $template->institution_id,
                (string) $template->event_type,
                (string) $template->locale,
            );
        });

        static::deleted(static function (NotificationTemplate $template): void {
            NotificationTemplateService::flushTemplateCache(
                (int) $template->institution_id,
                (string) $template->event_type,
                (string) $template->locale,
            );
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
