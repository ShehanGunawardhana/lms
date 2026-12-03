<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\LiveQuizRun;
use App\Models\User;

class LiveQuizRunPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
            RoleName::Student->value,
        ]);
    }

    public function view(User $user, LiveQuizRun $run): bool
    {
        if (! $this->belongsToSameInstitution($user, $run)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ])) {
            return true;
        }

        return $user->hasRole(RoleName::Student->value) && $run->isActive();
    }

    public function control(User $user, LiveQuizRun $run): bool
    {
        if (! $this->belongsToSameInstitution($user, $run)) {
            return false;
        }

        if ($user->hasRole(RoleName::Admin->value)) {
            return true;
        }

        if (! $user->hasRole(RoleName::Teacher->value)) {
            return false;
        }

        $quiz = $run->quiz()->withoutGlobalScopes()->first();
        if ($quiz !== null && (int) $quiz->created_by === (int) $user->id) {
            return true;
        }

        $schoolClass = $run->schoolClass()->withoutGlobalScopes()->first();

        return $schoolClass !== null && (int) $schoolClass->teacher_id === (int) $user->id;
    }
}
