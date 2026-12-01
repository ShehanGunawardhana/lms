<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\FreeCard;
use App\Models\User;

class FreeCardPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any free cards.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ]);
    }

    /**
     * Determine whether the user can view the specific free card.
     */
    public function view(User $user, FreeCard $freeCard): bool
    {
        if (! $this->belongsToSameInstitution($user, $freeCard)) {
            return false;
        }

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        // Student can view their own free card
        if ($user->hasRole(RoleName::Student->value)) {
            return (int) $freeCard->student?->user_id === (int) $user->id;
        }

        // Guardian can view their ward's free card
        if ($user->hasRole(RoleName::Parent->value) && $freeCard->student !== null) {
            return $freeCard->student->isGuardian($user);
        }

        // Lecturer can view free cards for their assigned class
        if ($user->hasRole(RoleName::Teacher->value) && $freeCard->class_id !== null && $freeCard->schoolClass !== null) {
            return (int) $freeCard->schoolClass->teacher_id === (int) $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can create free cards.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ]);
    }

    /**
     * Determine whether the user can update the free card.
     */
    public function update(User $user, FreeCard $freeCard): bool
    {
        if (! $this->belongsToSameInstitution($user, $freeCard)) {
            return false;
        }

        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ]);
    }

    /**
     * Determine whether the user can revoke the free card.
     */
    public function revoke(User $user, FreeCard $freeCard): bool
    {
        return $this->update($user, $freeCard);
    }

    /**
     * Determine whether the user can renew the free card.
     */
    public function renew(User $user, FreeCard $freeCard): bool
    {
        return $this->update($user, $freeCard);
    }

    /**
     * Determine whether the user can delete the free card.
     */
    public function delete(User $user, FreeCard $freeCard): bool
    {
        return $this->update($user, $freeCard);
    }
}
