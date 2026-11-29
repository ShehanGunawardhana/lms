<?php

declare(strict_types=1);

namespace App\Enums;

enum ApplicationStatus: string
{
    case Applied = 'applied';
    case LecturerApproved = 'lecturer_approved';
    case Rejected = 'rejected';
    case Registered = 'registered';

    public function label(): string
    {
        return match ($this) {
            self::Applied => 'Applied (Pending Lecturer Review)',
            self::LecturerApproved => 'Lecturer Approved (Awaiting Admin Registration)',
            self::Rejected => 'Application Rejected',
            self::Registered => 'Registered & ID Issued',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Applied => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border-amber-200',
            self::LecturerApproved => 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300 border-blue-200',
            self::Rejected => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 border-rose-200',
            self::Registered => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border-emerald-200',
        };
    }
}
