<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ScanLog;
use App\Models\User;

class ScanLogPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ]);
    }

    public function view(User $user, ScanLog $scanLog): bool
    {
        if (! $this->belongsToSameInstitution($user, $scanLog)) {
            return false;
        }

        return $this->viewAny($user);
    }
}
