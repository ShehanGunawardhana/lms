<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Receipt;
use App\Models\User;

class ReceiptPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ]);
    }

    public function view(User $user, Receipt $receipt): bool
    {
        if (! $this->belongsToSameInstitution($user, $receipt)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            return true;
        }

        $payment = $receipt->payment;
        if ($payment === null) {
            return false;
        }

        $payment->loadMissing(['student', 'schoolClass']);
        $student = $payment->student;

        if ($user->hasRole(RoleName::Parent->value) && $student !== null) {
            return $student->isGuardian($user);
        }

        if ($user->hasRole(RoleName::Student->value) && $student !== null) {
            return (int) $student->user_id === (int) $user->id;
        }

        return false;
    }

    public function download(User $user, Receipt $receipt): bool
    {
        return $this->view($user, $receipt);
    }
}
