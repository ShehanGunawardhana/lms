<?php

declare(strict_types=1);

namespace App\Enums;

enum StudentStatus: string
{
    case Applied = 'applied';
    case LecturerApproved = 'lecturer_approved';
    case Registered = 'registered';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Left = 'left';

    public function label(): string
    {
        return match ($this) {
            self::Applied => __('Applied'),
            self::LecturerApproved => __('Lecturer Approved'),
            self::Registered => __('Registered'),
            self::Active => __('Active'),
            self::Rejected => __('Rejected'),
            self::Suspended => __('Suspended'),
            self::Left => __('Left'),
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Applied => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700',
            self::LecturerApproved => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800',
            self::Registered => 'bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300 border-blue-200 dark:border-blue-800',
            self::Active => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
            self::Rejected => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border-rose-200 dark:border-rose-800',
            self::Suspended => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border-amber-200 dark:border-amber-800',
            self::Left => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border-rose-200 dark:border-rose-800',
        };
    }

    /**
     * Allowed state machine transitions according to §5.3.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Registered => [self::Active, self::Suspended, self::Left],
            self::Active => [self::Suspended, self::Left],
            self::Suspended => [self::Active, self::Left],
            self::Left, self::Rejected, self::Applied, self::LecturerApproved => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return false;
        }

        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Left || $this === self::Rejected;
    }

    public function allowsPortalAccess(): bool
    {
        return $this === self::Registered || $this === self::Active;
    }
}
