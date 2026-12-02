<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;

class PaymentPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $this->belongsToSameInstitution($user, $payment)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            return true;
        }

        if ($user->hasRole(RoleName::Teacher->value) && $payment->schoolClass !== null) {
            return (int) $payment->schoolClass->teacher_id === (int) $user->id;
        }

        if ($user->hasRole(RoleName::Parent->value) && $payment->student !== null) {
            return $payment->student->isGuardian($user);
        }

        if ($user->hasRole(RoleName::Student->value) && $payment->student !== null) {
            return (int) $payment->student->user_id === (int) $user->id;
        }

        return false;
    }

    public function submitSlip(User $user, Student $student): bool
    {
        if (! $this->belongsToSameInstitution($user, $student)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            return true;
        }

        if ($user->hasRole(RoleName::Student->value)) {
            return (int) $student->user_id === (int) $user->id;
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            return $student->isGuardian($user);
        }

        return false;
    }

    public function review(User $user, Payment $payment): bool
    {
        if (! $this->belongsToSameInstitution($user, $payment)) {
            return false;
        }

        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }
}
