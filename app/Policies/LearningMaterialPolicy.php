<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Models\LearningMaterial;
use App\Models\SchoolClass;
use App\Models\User;

class LearningMaterialPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
            RoleName::Student->value,
            RoleName::Parent->value,
            RoleName::PrintingStaff->value,
        ]);
    }

    public function view(User $user, LearningMaterial $material): bool
    {
        if (! $this->belongsToSameInstitution($user, $material)) {
            return false;
        }

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        if ($user->hasRole(RoleName::Teacher->value) && $material->schoolClass !== null) {
            return (int) $material->schoolClass->teacher_id === (int) $user->id;
        }

        if ($user->hasRole(RoleName::PrintingStaff->value)) {
            return (bool) $material->is_printable;
        }

        if ($user->hasRole(RoleName::Student->value)) {
            return $user->student()
                ->whereHas('enrollments', fn ($q) => $q->where('class_id', $material->class_id)->where('status', EnrollmentStatus::Active->value))
                ->exists();
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            return $user->guardian()
                ->whereHas('students.enrollments', fn ($q) => $q->where('class_id', $material->class_id)->where('status', EnrollmentStatus::Active->value))
                ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ]);
    }

    public function createForClass(User $user, SchoolClass $schoolClass): bool
    {
        if (! $this->belongsToSameInstitution($user, $schoolClass)) {
            return false;
        }

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        return $user->hasRole(RoleName::Teacher->value)
            && (int) $schoolClass->teacher_id === (int) $user->id;
    }

    public function update(User $user, LearningMaterial $material): bool
    {
        if (! $this->belongsToSameInstitution($user, $material)) {
            return false;
        }

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        return $user->hasRole(RoleName::Teacher->value)
            && $material->schoolClass !== null
            && (int) $material->schoolClass->teacher_id === (int) $user->id;
    }

    public function delete(User $user, LearningMaterial $material): bool
    {
        return $this->update($user, $material);
    }
}
