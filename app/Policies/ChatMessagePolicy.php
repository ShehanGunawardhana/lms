<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;

class ChatMessagePolicy extends BasePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isSuspended() || $user->isDeactivated()) {
            return false;
        }

        return null;
    }

    public function view(User $user, ChatMessage $message): bool
    {
        if (! $this->belongsToSameInstitution($user, $message)) {
            return false;
        }

        $thread = $message->thread()->withoutGlobalScope(InstitutionScope::class)->first();

        return $thread !== null && $thread->isParticipant($user);
    }

    public function report(User $user, ChatMessage $message): bool
    {
        if (! $this->belongsToSameInstitution($user, $message)) {
            return false;
        }

        if ((int) $message->sender_id === (int) $user->id) {
            return false;
        }

        $thread = $message->thread()->withoutGlobalScope(InstitutionScope::class)->first();

        return $thread !== null && $thread->isParticipant($user);
    }

    public function audit(User $user, ChatMessage $message): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $this->belongsToSameInstitution($user, $message) && $user->can('chat.audit');
    }
}
