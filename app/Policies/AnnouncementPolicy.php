<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AnnouncementScope;
use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AnnouncementService;

class AnnouncementPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isSuspended() && ! $user->isDeactivated();
    }

    public function view(User $user, Announcement $announcement): bool
    {
        if (! $this->belongsToSameInstitution($user, $announcement)) {
            return false;
        }

        if ($user->hasRole(RoleName::Admin->value) || (int) $announcement->created_by === (int) $user->id) {
            return true;
        }

        if (! $announcement->isPublished()) {
            return false;
        }

        return app(AnnouncementService::class)->isUserInAudience($user, $announcement);
    }

    public function create(User $user, ?SchoolClass $schoolClass = null, ?AnnouncementScope $scope = null): bool
    {
        if ($user->hasRole(RoleName::Admin->value)) {
            return $schoolClass === null || $this->belongsToSameInstitution($user, $schoolClass);
        }

        if ($user->hasRole(RoleName::Teacher->value)) {
            if ($scope !== null && $scope !== AnnouncementScope::ClassTarget) {
                return false;
            }

            if ($schoolClass === null) {
                return true;
            }

            return $this->belongsToSameInstitution($user, $schoolClass)
                && (int) $schoolClass->teacher_id === (int) $user->id;
        }

        return false;
    }

    public function update(User $user, Announcement $announcement): bool
    {
        if (! $this->belongsToSameInstitution($user, $announcement)) {
            return false;
        }

        if ($user->hasRole(RoleName::Admin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::Teacher->value)
            && (int) $announcement->created_by === (int) $user->id;
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }
}
