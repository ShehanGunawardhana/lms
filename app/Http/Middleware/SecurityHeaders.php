<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies defensive HTTP security headers and a configurable Content-Security-Policy
 * across all web responses (§14, T-16.2).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! (bool) config('portal.security.headers_enabled', true)) {
            return $response;
        }

        $response->headers->set(
            'X-Frame-Options',
            (string) config('portal.security.x_frame_options', 'SAMEORIGIN')
        );
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set(
            'Referrer-Policy',
            (string) config('portal.security.referrer_policy', 'strict-origin-when-cross-origin')
        );
        $response->headers->set(
            'Permissions-Policy',
            (string) config('portal.security.permissions_policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()')
        );
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if ((bool) config('portal.security.hsts_enabled', true) && (app()->isProduction() || $request->isSecure())) {
            $maxAge = max(0, (int) config('portal.security.hsts_max_age', 31536000));
            $response->headers->set('Strict-Transport-Security', "max-age={$maxAge}; includeSubDomains");
        }

        if ((bool) config('portal.security.csp_enabled', true)) {
            $headerName = (bool) config('portal.security.csp_report_only', false)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';

            $response->headers->set($headerName, $this->buildContentSecurityPolicy());
        }

        return $response;
    }

    private function buildContentSecurityPolicy(): string
    {
        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'object-src' => ["'none'"],
            'script-src' => $this->mergeSources(
                ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
                config('portal.security.csp.extra_script_src', [])
            ),
            'style-src' => $this->mergeSources(
                ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net'],
                config('portal.security.csp.extra_style_src', [])
            ),
            'font-src' => ["'self'", 'https://fonts.bunny.net', 'data:'],
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'media-src' => ["'self'", 'blob:', 'https:'],
            'connect-src' => $this->mergeSources(
                ["'self'", 'ws:', 'wss:'],
                config('portal.security.csp.extra_connect_src', [])
            ),
            'frame-src' => $this->mergeSources(
                ["'self'", 'https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'],
                config('portal.security.csp.extra_frame_src', [])
            ),
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
        ];

        $parts = [];

        foreach ($directives as $directive => $sources) {
            $parts[] = $directive.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    /**
     * @param  array<int, string>  $baseSources
     * @return array<int, string>
     */
    private function mergeSources(array $baseSources, mixed $extraSources): array
    {
        if (is_string($extraSources)) {
            $extraSources = preg_split('/[\s,]+/', trim($extraSources)) ?: [];
        }

        if (! is_array($extraSources)) {
            return $baseSources;
        }

        $sanitized = array_values(array_filter(
            array_map(static fn (mixed $source): string => is_string($source) ? trim($source) : '', $extraSources),
            static fn (string $source): bool => $source !== ''
        ));

        return array_values(array_unique([...$baseSources, ...$sanitized]));
    }
}
