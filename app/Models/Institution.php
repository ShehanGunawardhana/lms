<?php

namespace App\Models;

use App\Enums\InstitutionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Institution extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'type',
        'logo_file_id',
        'timezone',
        'locale',
        'status',
    ];

    protected $casts = [
        'type' => InstitutionType::class,
    ];

    protected static function booted(): void
    {
        static::saved(static function (Institution $institution): void {
            self::flushCaches((int) $institution->id);
        });

        static::deleted(static function (Institution $institution): void {
            self::flushCaches((int) $institution->id);
        });
    }

    public static function timezoneCacheKey(int $institutionId): string
    {
        return "portal:institution:{$institutionId}:timezone";
    }

    public static function nameCacheKey(int $institutionId): string
    {
        return "portal:institution:{$institutionId}:name";
    }

    public static function flushCaches(int $institutionId): void
    {
        Cache::forget(self::timezoneCacheKey($institutionId));
        Cache::forget(self::nameCacheKey($institutionId));
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class);
    }

    /**
     * @return BelongsTo<FileAsset, $this>
     */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(FileAsset::class, 'logo_file_id');
    }
}
