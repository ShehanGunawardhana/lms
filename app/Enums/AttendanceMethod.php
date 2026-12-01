<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceMethod: string
{
    case Qr = 'qr';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Qr => __('QR Scan'),
            self::Manual => __('Manual Entry'),
        };
    }
}
