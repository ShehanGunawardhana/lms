<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

interface WebPushChannelInterface
{
    /**
     * Deliver a PWA Web Push notification payload to the given user's active push subscriptions.
     *
     * @param  array<string, mixed>  $data
     * @return int Number of push endpoints dispatched
     */
    public function sendToUser(
        User $user,
        string $title,
        string $message,
        ?string $url = null,
        array $data = [],
    ): int;
}
