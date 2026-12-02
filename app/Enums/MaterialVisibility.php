<?php

declare(strict_types=1);

namespace App\Enums;

enum MaterialVisibility: string
{
    case PaidOnly = 'paid_only';
    case Preview = 'preview';

    public function label(): string
    {
        return match ($this) {
            self::PaidOnly => __('Paid Students Only'),
            self::Preview => __('Free Preview'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PaidOnly => 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
            self::Preview => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
        };
    }
}
