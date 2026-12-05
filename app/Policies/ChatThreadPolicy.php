<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ChatThread;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ChatThreadService;

class ChatThreadPolicy extends BasePolicy
{
    public function __construct(
        private ChatThreadService $chatThreadService,
    ) {}

    /**
     * Disable automatic SuperAdmin bypass so 1:1 participant and forbidden-pair gates are never skipped.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isSuspended() || $user->isDeactivated()) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        if (! $user->hasAnyRole([
            RoleName::Teacher->value,
            RoleName::Parent->value,
            RoleName::Student->value,
        ])) {
            return false;
        }

        return $this->chatThreadService->isChatEnabled($user->institution_id !== null ? (int) $user->institution_id : null);
    }

    public function view(User $user, ChatThread $thread): bool
    {
        return $this->belongsToSameInstitution($user, $thread)
            && $thread->isParticipant($user);
    }

    public function create(User $user, User $recipient, SchoolClass $schoolClass, ?Student $student = null): bool
    {
        return $this->chatThreadService->canUsersChatInClass($user, $recipient, $schoolClass, $student);
    }

    public function sendMessage(User $user, ChatThread $thread): bool
    {
        if (! $this->belongsToSameInstitution($user, $thread)) {
            return false;
        }

        try {
            $this->chatThreadService->guardParticipantCanSend($thread, $user);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function close(User $user, ChatThread $thread): bool
    {
        if (! $this->belongsToSameInstitution($user, $thread)) {
            return false;
        }

        if ((int) $user->id === (int) $thread->teacher_id && $user->hasRole(RoleName::Teacher->value)) {
            return true;
        }

        return $user->hasRole(RoleName::SuperAdmin->value)
            || ($user->hasRole(RoleName::Admin->value) && $user->can('chat.audit'));
    }

    public function audit(User $user, ChatThread $thread): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $this->belongsToSameInstitution($user, $thread) && $user->can('chat.audit');
    }
}
