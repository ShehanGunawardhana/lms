<?php

declare(strict_types=1);

namespace App\Enums;

enum AnnouncementScope: string
{
    case Everyone = 'everyone';
    case ClassTarget = 'class';
    case Group = 'group';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => __('Everyone (Institution)'),
            self::ClassTarget => __('Specific Class'),
            self::Group => __('Group / Batch'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Everyone => 'bg-indigo-100 text-indigo-800 border-indigo-200',
            self::ClassTarget => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::Group => 'bg-amber-100 text-amber-800 border-amber-200',
        };
    }
}
