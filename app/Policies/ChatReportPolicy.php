<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ChatReport;
use App\Models\User;

class ChatReportPolicy extends BasePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isSuspended() || $user->isDeactivated()) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value) || $user->can('chat.audit');
    }

    public function view(User $user, ChatReport $report): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if (! $this->belongsToSameInstitution($user, $report)) {
            return false;
        }

        return (int) $report->reported_by === (int) $user->id || $user->can('chat.audit');
    }

    public function review(User $user, ChatReport $report): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $this->belongsToSameInstitution($user, $report) && $user->can('chat.audit');
    }
}
