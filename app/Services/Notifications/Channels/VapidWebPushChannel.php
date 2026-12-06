<?php

declare(strict_types=1);

namespace App\Services\Notifications\Channels;

use App\Contracts\WebPushChannelInterface;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VapidWebPushChannel implements WebPushChannelInterface
{
    /**
     * Deliver a PWA Web Push ping across the user's registered service-worker endpoints (§12).
     *
     * @param  array<string, mixed>  $data
     */
    public function sendToUser(
        User $user,
        string $title,
        string $message,
        ?string $url = null,
        array $data = [],
    ): int {
        $subscriptions = PushSubscription::query()
            ->where('user_id', $user->id)
            ->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $driver = (string) config('portal.web_push.driver', 'log');
        $publicKey = (string) config('portal.web_push.vapid_public_key', '');
        $privateKey = (string) config('portal.web_push.vapid_private_key', '');
        $subject = (string) config('portal.web_push.vapid_subject', 'mailto:admin@portal.local');

        $payload = [
            'title' => $title,
            'body' => $message,
            'icon' => '/icons/icon-192.png',
            'badge' => '/icons/icon-192.png',
            'url' => $url ?? '/notifications',
            'data' => $data,
        ];

        $delivered = 0;

        foreach ($subscriptions as $subscription) {
            if ($driver === 'vapid' && $publicKey !== '' && $privateKey !== '') {
                $sent = $this->sendVapidPing($subscription, $publicKey, $privateKey, $subject);
                if (! $sent) {
                    continue;
                }
            } else {
                Log::info('[PWA PUSH DRIVER: LOG] Dispatching Web Push notification', [
                    'user_id' => $user->id,
                    'subscription_id' => $subscription->id,
                    'endpoint' => $subscription->endpoint,
                    'payload' => $payload,
                    'timestamp' => now()->toIso8601String(),
                ]);
            }

            $subscription->update(['last_used_at' => now()]);
            $delivered++;
        }

        return $delivered;
    }

    private function sendVapidPing(
        PushSubscription $subscription,
        string $publicKey,
        string $privateKey,
        string $subject,
    ): bool {
        $parts = parse_url($subscription->endpoint);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $audience = $parts['scheme'].'://'.$parts['host'].(! empty($parts['port']) ? ':'.$parts['port'] : '');
        $jwt = $this->buildVapidJwt($audience, $subject, $privateKey);
        if ($jwt === null) {
            Log::warning('[PWA PUSH] Unable to sign VAPID JWT token; check VAPID_PRIVATE_KEY configuration.');

            return false;
        }

        try {
            $response = Http::timeout(6)
                ->withHeaders([
                    'TTL' => '86400',
                    'Urgency' => 'normal',
                    'Authorization' => "vapid t={$jwt}, k={$publicKey}",
                    'Content-Length' => '0',
                ])
                ->post($subscription->endpoint);

            if (in_array($response->status(), [404, 410], true)) {
                $subscription->delete();

                return false;
            }

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('[PWA PUSH] Web Push endpoint delivery failed', [
                'subscription_id' => $subscription->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function buildVapidJwt(string $audience, string $subject, string $privateKeyPem): ?string
    {
        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'aud' => $audience,
            'exp' => now()->addHours(12)->timestamp,
            'sub' => $subject,
        ]));

        $unsigned = "{$header}.{$claims}";
        $signature = '';
        $normalizedKey = str_replace('\n', "\n", $privateKeyPem);

        $ok = @openssl_sign($unsigned, $signature, $normalizedKey, OPENSSL_ALGO_SHA256);
        if (! $ok || $signature === '') {
            return null;
        }

        return "{$unsigned}.".$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
