<?php

declare(strict_types=1);

namespace App\Enums;

enum FreeCardType: string
{
    case Full = 'full';
    case Half = 'half';

    public function label(): string
    {
        return match ($this) {
            self::Full => __('Full Waiver (100%)'),
            self::Half => __('Half Concession (50%)'),
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Full => __('Full Free Card'),
            self::Half => __('Half Free Card'),
        };
    }

    public function discountRate(): float
    {
        return match ($this) {
            self::Full => 1.0,
            self::Half => 0.5,
        };
    }

    public function discountPercentage(): int
    {
        return match ($this) {
            self::Full => 100,
            self::Half => 50,
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Full => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
            self::Half => 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300 border-sky-200 dark:border-sky-800',
        };
    }
}
