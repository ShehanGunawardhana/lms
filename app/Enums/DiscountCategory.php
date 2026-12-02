<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountCategory: string
{
    case Sibling = 'sibling';
    case HalfFee = 'half_fee';
    case Merit = 'merit';
    case FinancialAid = 'financial_aid';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Sibling => __('Sibling Discount'),
            self::HalfFee => __('Half-Fee Concession'),
            self::Merit => __('Merit Scholarship'),
            self::FinancialAid => __('Financial Aid'),
            self::Custom => __('Custom Discount'),
        };
    }

    public function defaultPercent(): ?float
    {
        return match ($this) {
            self::HalfFee => 50.0,
            default => null,
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Sibling => 'bg-sky-100 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300',
            self::HalfFee => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
            self::Merit => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
            self::FinancialAid => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
            self::Custom => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
        };
    }
}
