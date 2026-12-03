<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\PrintRecord;
use App\Models\User;

class PrintRecordPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::PrintingStaff->value,
        ]);
    }

    public function view(User $user, PrintRecord $printRecord): bool
    {
        if (! $this->belongsToSameInstitution($user, $printRecord)) {
            return false;
        }

        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::PrintingStaff->value,
        ]);
    }
}
