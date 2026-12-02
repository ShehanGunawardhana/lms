<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Discount;
use App\Models\User;

class DiscountPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }

    public function view(User $user, Discount $discount): bool
    {
        if (! $this->belongsToSameInstitution($user, $discount)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            return true;
        }

        if ($user->hasRole(RoleName::Teacher->value) && $discount->class_id !== null && $discount->schoolClass !== null) {
            return (int) $discount->schoolClass->teacher_id === (int) $user->id;
        }

        if ($user->hasRole(RoleName::Parent->value) && $discount->student !== null) {
            return $discount->student->isGuardian($user);
        }

        if ($user->hasRole(RoleName::Student->value) && $discount->student !== null) {
            return (int) $discount->student->user_id === (int) $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }

    public function update(User $user, Discount $discount): bool
    {
        if (! $this->belongsToSameInstitution($user, $discount)) {
            return false;
        }

        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }

    public function delete(User $user, Discount $discount): bool
    {
        return $this->update($user, $discount);
    }
}
