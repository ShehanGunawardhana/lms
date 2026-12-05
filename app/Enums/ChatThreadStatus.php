<?php

declare(strict_types=1);

namespace App\Enums;

enum ChatThreadStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Closed => __('Closed'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::Closed => 'bg-amber-100 text-amber-800 border-amber-200',
            self::Archived => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    public function allowsMessages(): bool
    {
        return $this === self::Active;
    }
}
