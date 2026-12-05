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
}
