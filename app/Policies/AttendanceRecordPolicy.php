<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
            RoleName::AttendanceMarshal->value,
        ]);
    }

    public function view(User $user, AttendanceRecord $record): bool
    {
        if (! $this->belongsToSameInstitution($user, $record)) {
            return false;
        }

        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ])) {
            return true;
        }

        if ($user->hasRole(RoleName::Teacher->value) && $record->session?->schoolClass !== null) {
            return (int) $record->session->schoolClass->teacher_id === (int) $user->id;
        }

        if ($user->hasRole(RoleName::Parent->value) && $record->student !== null) {
            return $record->student->isGuardian($user);
        }

        if ($user->hasRole(RoleName::Student->value) && $record->student !== null) {
            return (int) $record->student->user_id === (int) $user->id;
        }

        return false;
    }

    public function scan(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ]);
    }

    public function markManual(User $user, ?AttendanceRecord $record = null): bool
    {
        if ($record !== null && ! $this->belongsToSameInstitution($user, $record)) {
            return false;
        }

        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
        ]);
    }
}
