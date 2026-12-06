<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\NotificationTemplate;
use App\Models\User;

class NotificationTemplatePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value) || $user->can('settings.manage');
    }

    public function view(User $user, NotificationTemplate $template): bool
    {
        return $this->belongsToSameInstitution($user, $template) && $this->viewAny($user);
    }

    public function update(User $user, NotificationTemplate $template): bool
    {
        return $this->belongsToSameInstitution($user, $template) && $this->viewAny($user);
    }

    public function delete(User $user, NotificationTemplate $template): bool
    {
        return $this->update($user, $template);
    }
}
