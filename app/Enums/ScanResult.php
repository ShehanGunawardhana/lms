<?php

declare(strict_types=1);

namespace App\Enums;

enum ScanResult: string
{
    case Ok = 'ok';
    case Duplicate = 'duplicate';
    case OutsideWindow = 'outside_window';
    case NotEnrolled = 'not_enrolled';
    case Revoked = 'revoked';
    case Unknown = 'unknown';
    case BlockedUnpaid = 'blocked_unpaid';

    public function label(): string
    {
        return match ($this) {
            self::Ok => __('Marked'),
            self::Duplicate => __('Already Marked'),
            self::OutsideWindow => __('Outside Scan Window'),
            self::NotEnrolled => __('Not Enrolled / No Session'),
            self::Revoked => __('Revoked / Blocked'),
            self::Unknown => __('Unknown Card'),
            self::BlockedUnpaid => __('Blocked: Fee Unpaid'),
        };
    }

    public function isSuccess(): bool
    {
        return $this === self::Ok;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Ok => 'green',
            self::Duplicate => 'amber',
            self::OutsideWindow, self::NotEnrolled, self::Revoked, self::Unknown, self::BlockedUnpaid => 'red',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Ok => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
            self::Duplicate => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border-amber-200 dark:border-amber-800',
            self::OutsideWindow, self::NotEnrolled, self::Revoked, self::Unknown, self::BlockedUnpaid => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border-rose-200 dark:border-rose-800',
        };
    }
}
