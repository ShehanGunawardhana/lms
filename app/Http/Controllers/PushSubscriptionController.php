<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user === null || $user->isSuspended() || $user->isDeactivated()) {
            abort(403);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'keys' => ['nullable', 'array'],
            'keys.p256dh' => ['nullable', 'string', 'max:255'],
            'keys.auth' => ['nullable', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'max:32'],
        ]);

        $endpoint = trim((string) $validated['endpoint']);
        $endpointHash = hash('sha256', $endpoint);
        $keys = is_array($validated['keys'] ?? null) ? $validated['keys'] : [];

        $subscription = PushSubscription::updateOrCreate(
            [
                'user_id' => $user->id,
                'endpoint_hash' => $endpointHash,
            ],
            [
                'institution_id' => $user->institution_id,
                'endpoint' => $endpoint,
                'public_key' => isset($keys['p256dh']) ? (string) $keys['p256dh'] : null,
                'auth_token' => isset($keys['auth']) ? (string) $keys['auth'] : null,
                'content_encoding' => isset($validated['contentEncoding']) && trim((string) $validated['contentEncoding']) !== ''
                    ? trim((string) $validated['contentEncoding'])
                    : 'aes128gcm',
                'user_agent' => mb_strimwidth((string) ($request->userAgent() ?? ''), 0, 250, ''),
                'last_used_at' => now(),
            ],
        );

        return response()->json([
            'status' => 'subscribed',
            'id' => $subscription->id,
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
        ]);

        $endpointHash = hash('sha256', trim((string) $validated['endpoint']));

        $deleted = PushSubscription::query()
            ->where('user_id', $user->id)
            ->where('endpoint_hash', $endpointHash)
            ->delete();

        return response()->json([
            'status' => 'unsubscribed',
            'deleted' => $deleted,
        ]);
    }
}
