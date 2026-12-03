<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ReprintRequest;
use App\Models\User;

class ReprintRequestPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::PrintingStaff->value,
        ]);
    }

    public function view(User $user, ReprintRequest $reprintRequest): bool
    {
        if (! $this->belongsToSameInstitution($user, $reprintRequest)) {
            return false;
        }

        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function decide(User $user, ReprintRequest $reprintRequest): bool
    {
        if (! $this->belongsToSameInstitution($user, $reprintRequest)) {
            return false;
        }

        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ]);
    }
}
