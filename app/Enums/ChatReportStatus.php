<?php

declare(strict_types=1);

namespace App\Enums;

enum ChatReportStatus: string
{
    case Open = 'open';
    case Reviewed = 'reviewed';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Reviewed => __('Reviewed'),
            self::Dismissed => __('Dismissed'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-rose-100 text-rose-800 border-rose-200',
            self::Reviewed => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::Dismissed => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
