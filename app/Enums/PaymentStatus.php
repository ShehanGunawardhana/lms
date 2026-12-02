<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'approved';
    case Rejected = 'rejected';
    case FreeCard = 'free_card';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => __('Unpaid'),
            self::Pending => __('Pending Verification'),
            self::Paid => __('Paid'),
            self::Rejected => __('Rejected'),
            self::FreeCard => __('Free Card Exempt'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Unpaid => 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
            self::Pending => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
            self::Paid => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
            self::Rejected => 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300',
            self::FreeCard => 'bg-purple-100 text-purple-700 dark:bg-purple-950/60 dark:text-purple-300',
        };
    }
}
