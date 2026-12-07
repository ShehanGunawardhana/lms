<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    public const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        protected InstitutionContext $context
    ) {}

    public static function cacheKey(int $institutionId): string
    {
        return "portal:settings:institution:{$institutionId}";
    }

    public static function flushCache(int $institutionId): void
    {
        Cache::forget(self::cacheKey($institutionId));
    }

    /**
     * Retrieve a setting value for the active institution, falling back to config/portal.php.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $institutionId = $this->context->id();

        if ($institutionId !== null) {
            return $this->getForInstitution($institutionId, $key, $default);
        }

        return config("portal.{$key}", $default);
    }

    /**
     * Retrieve a cached setting value for a specific institution without repeated SQL queries (§15).
     */
    public function getForInstitution(int $institutionId, string $key, mixed $default = null): mixed
    {
        $map = $this->getInstitutionSettingsMap($institutionId);

        if (array_key_exists($key, $map)) {
            return $map[$key];
        }

        return config("portal.{$key}", $default);
    }

    /**
     * Save or update a setting for the current institution and invalidate cache.
     */
    public function set(string $key, mixed $value, ?string $type = null): Setting
    {
        $institutionId = $this->context->id();

        if ($institutionId === null) {
            throw new \RuntimeException('Cannot save setting without an active institution context.');
        }

        if ($type === null) {
            $type = match (gettype($value)) {
                'boolean' => 'boolean',
                'integer' => 'integer',
                'double' => 'float',
                'array' => 'json',
                default => 'string',
            };
        }

        $storedValue = is_array($value) ? json_encode($value) : (string) $value;
        if (is_bool($value)) {
            $storedValue = $value ? '1' : '0';
        }

        $setting = Setting::updateOrCreate(
            [
                'institution_id' => $institutionId,
                'key' => $key,
            ],
            [
                'value' => $storedValue,
                'type' => $type,
            ]
        );

        self::flushCache($institutionId);

        return $setting;
    }

    /**
     * Check if a specific portal module is enabled.
     */
    public function isModuleEnabled(string $module): bool
    {
        return (bool) $this->get("modules.{$module}", false);
    }

    /**
     * Get all settings merged with configuration defaults.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $defaults = config('portal', []);
        $institutionId = $this->context->id();

        if ($institutionId === null) {
            return $defaults;
        }

        foreach ($this->getInstitutionSettingsMap($institutionId) as $key => $value) {
            Arr::set($defaults, $key, $value);
        }

        return $defaults;
    }

    /**
     * @return array<string, mixed>
     */
    private function getInstitutionSettingsMap(int $institutionId): array
    {
        /** @var array<string, mixed> $map */
        $map = Cache::remember(
            self::cacheKey($institutionId),
            self::CACHE_TTL_SECONDS,
            static function () use ($institutionId): array {
                $records = Setting::query()
                    ->where('institution_id', $institutionId)
                    ->get(['key', 'value', 'type']);

                $result = [];
                foreach ($records as $record) {
                    $result[$record->key] = $record->getTypedValue();
                }

                return $result;
            }
        );

        return $map;
    }
}
