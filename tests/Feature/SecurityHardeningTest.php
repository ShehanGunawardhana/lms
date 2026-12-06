<?php

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\User;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->institution = Institution::factory()->create();
    app(InstitutionContext::class)->set($this->institution);
    RateLimiter::clear('test');
});

describe('Security Headers & Content-Security-Policy (T-16.2)', function () {
    it('attaches defensive security headers and CSP to public web responses', function () {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-XSS-Protection', '0')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');

        $permissions = (string) $response->headers->get('Permissions-Policy');
        expect($permissions)
            ->toContain('camera=(self)')
            ->toContain('microphone=()')
            ->toContain('geolocation=()');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        expect($csp)
            ->toContain("default-src 'self'")
            ->toContain("object-src 'none'")
            ->toContain("frame-ancestors 'self'")
            ->toContain("base-uri 'self'")
            ->toContain("form-action 'self'")
            ->toContain('https://fonts.bunny.net')
            ->toContain('https://www.youtube.com')
            ->toContain('https://player.vimeo.com');
    });

    it('attaches security headers to authenticated dashboard responses', function () {
        $student = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $student->assignRole(RoleName::Student->value);

        $response = $this->actingAs($student)->get('/student/dashboard');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        expect($response->headers->get('Content-Security-Policy'))->not->toBeNull();
    });

    it('emits Strict-Transport-Security on HTTPS requests', function () {
        $response = $this->get('https://localhost/login');

        $response->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    });

    it('supports Content-Security-Policy-Report-Only mode and custom CSP directives', function () {
        config()->set('portal.security.csp_report_only', true);
        config()->set('portal.security.csp.extra_connect_src', 'https://reverb.portal.test');

        $response = $this->get('/login');

        $response->assertOk();
        expect($response->headers->get('Content-Security-Policy'))->toBeNull();

        $reportOnlyCsp = (string) $response->headers->get('Content-Security-Policy-Report-Only');
        expect($reportOnlyCsp)->toContain('https://reverb.portal.test');
    });

    it('allows disabling security headers via portal config', function () {
        config()->set('portal.security.headers_enabled', false);

        $response = $this->get('/login');

        $response->assertOk();
        expect($response->headers->get('X-Frame-Options'))->toBeNull();
        expect($response->headers->get('Content-Security-Policy'))->toBeNull();
    });
});

describe('Route Rate Limiters (T-16.2)', function () {
    it('registers named rate limiters for sensitive routes', function () {
        expect(RateLimiter::limiter('login'))->not->toBeNull();
        expect(RateLimiter::limiter('two-factor'))->not->toBeNull();
        expect(RateLimiter::limiter('passkeys'))->not->toBeNull();
        expect(RateLimiter::limiter('attendance-scan'))->not->toBeNull();
        expect(RateLimiter::limiter('phone-verification'))->not->toBeNull();
        expect(RateLimiter::limiter('public-submissions'))->not->toBeNull();
        expect(RateLimiter::limiter('file-uploads'))->not->toBeNull();
        expect(RateLimiter::limiter('file-downloads'))->not->toBeNull();
    });

    it('throttles phone verification OTP requests after 5 attempts per minute', function () {
        $user = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'phone' => '+94771234567',
        ]);
        $user->assignRole(RoleName::Parent->value);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->actingAs($user)
                ->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
                ->postJson('/verification/phone/send', [
                    'phone' => '+94771234567',
                ]);

            expect($response->status())->not->toBe(429);
        }

        $throttled = $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->postJson('/verification/phone/send', [
                'phone' => '+94771234567',
            ]);

        $throttled->assertStatus(429);
    });

    it('throttles login attempts after 5 failed requests per minute', function () {
        $user = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.41'])
                ->post('/login', [
                    'email' => $user->email,
                    'password' => 'wrong-password',
                ]);

            expect($response->status())->not->toBe(429);
        }

        $throttled = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.41'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);

        $throttled->assertStatus(429);
    });

    it('throttles public activation endpoints after 30 requests per minute', function () {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.42'])
                ->get('/student/activate');

            $response->assertOk();
        }

        $throttled = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.42'])
            ->get('/student/activate');

        $throttled->assertStatus(429);
    });

    it('throttles chunked file uploads after 60 requests per minute', function () {
        $teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $teacher->assignRole(RoleName::Teacher->value);

        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $response = $this->actingAs($teacher)
                ->withServerVariables(['REMOTE_ADDR' => '10.20.30.43'])
                ->postJson('/files/upload/chunk', []);

            expect($response->status())->not->toBe(429);
        }

        $throttled = $this->actingAs($teacher)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.30.43'])
            ->postJson('/files/upload/chunk', []);

        $throttled->assertStatus(429);
    });

    it('throttles signed file downloads after 120 requests per minute', function () {
        $student = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $student->assignRole(RoleName::Student->value);

        $signedUrl = URL::signedRoute('files.download', ['uuid' => '00000000-0000-0000-0000-000000000000']);

        for ($attempt = 1; $attempt <= 120; $attempt++) {
            $response = $this->actingAs($student)
                ->withServerVariables(['REMOTE_ADDR' => '10.20.30.44'])
                ->get($signedUrl);

            expect($response->status())->not->toBe(429);
        }

        $throttled = $this->actingAs($student)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.30.44'])
            ->get($signedUrl);

        $throttled->assertStatus(429);
    });
});

describe('Session Security Hardening (T-16.2)', function () {
    it('enforces encrypted, httpOnly, sameSite=lax session settings', function () {
        expect(config('session.encrypt'))->toBeTrue();
        expect(config('session.http_only'))->toBeTrue();
        expect(config('session.same_site'))->toBe('lax');
        expect(config('session.expire_on_close'))->toBeFalse();
    });

    it('enforces secure session cookies automatically in production environment defaults', function () {
        $previousAppEnv = getenv('APP_ENV');
        $previousEncrypt = getenv('SESSION_ENCRYPT');
        $previousSecure = getenv('SESSION_SECURE_COOKIE');

        putenv('APP_ENV=production');
        putenv('SESSION_ENCRYPT');
        putenv('SESSION_SECURE_COOKIE');

        unset($_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);
        unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
        $_ENV['APP_ENV'] = 'production';
        $_SERVER['APP_ENV'] = 'production';

        try {
            $sessionConfig = require config_path('session.php');

            expect($sessionConfig['encrypt'])->toBeTrue();
            expect($sessionConfig['http_only'])->toBeTrue();
            expect($sessionConfig['same_site'])->toBe('lax');
            expect($sessionConfig['secure'])->toBeTrue();
        } finally {
            $restoreEnv = static function (string $key, string|false $value): void {
                if ($value === false) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    putenv("{$key}={$value}");
                    $_ENV[$key] = $value;
                    $_SERVER[$key] = $value;
                }
            };

            $restoreEnv('APP_ENV', $previousAppEnv);
            $restoreEnv('SESSION_ENCRYPT', $previousEncrypt);
            $restoreEnv('SESSION_SECURE_COOKIE', $previousSecure);
        }
    });
});
