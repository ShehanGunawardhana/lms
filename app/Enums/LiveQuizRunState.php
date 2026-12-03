<?php

declare(strict_types=1);

namespace App\Enums;

enum LiveQuizRunState: string
{
    case Lobby = 'lobby';
    case Running = 'running';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Lobby => __('Lobby Open'),
            self::Running => __('Live Running'),
            self::Closed => __('Closed'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Lobby => 'bg-amber-100 text-amber-800 border-amber-200',
            self::Running => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::Closed => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Lobby || $this === self::Running;
    }
}
