<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\User;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->institution = Institution::create([
        'name' => 'A11y Academy',
        'slug' => 'a11y-academy',
        'type' => 'institute',
        'timezone' => 'UTC',
        'locale' => 'en',
        'status' => 'active',
    ]);
    app(InstitutionContext::class)->set($this->institution);
});

describe('Static Blade Accessibility & Responsive Layout Integrity (T-16.4)', function () {
    it('ensures every image tag has alt text, iframes have titles, tables scroll on mobile, and viewport allows pinch-zoom', function () {
        $viewsRoot = resource_path('views');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsRoot));

        $missingAlt = [];
        $missingIframeTitle = [];
        $blockedZoom = [];
        $unwrappedTables = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());
            $isPdf = str_contains($path, '/pdf/');
            $contents = file_get_contents($file->getPathname()) ?: '';
            $lines = preg_split("/\r\n|\n|\r/", $contents) ?: [];

            if (preg_match('/user-scalable\s*=\s*no|maximum-scale\s*=\s*1/i', $contents) === 1) {
                $blockedZoom[] = $path;
            }

            foreach ($lines as $index => $line) {
                if (str_contains($line, '<img')) {
                    $block = implode("\n", array_slice($lines, $index, 5));
                    if (preg_match('/\balt\s*=/i', $block) !== 1) {
                        $missingAlt[] = "{$path}:".($index + 1);
                    }
                }

                if (str_contains($line, '<iframe')) {
                    $block = implode("\n", array_slice($lines, $index, 8));
                    if (preg_match('/\btitle\s*=/i', $block) !== 1) {
                        $missingIframeTitle[] = "{$path}:".($index + 1);
                    }
                }
            }

            if (! $isPdf && str_contains($contents, '<table') && ! str_contains($contents, 'overflow-x-auto')) {
                $unwrappedTables[] = $path;
            }
        }

        expect($missingAlt)->toBe([]);
        expect($missingIframeTitle)->toBe([]);
        expect($blockedZoom)->toBe([]);
        expect($unwrappedTables)->toBe([]);
    });
});

describe('Rendered Key Screens Accessibility & Mobile Shell Checks (T-16.4)', function () {
    it('renders public and auth screens with skip links, main landmarks, h1 headings, and zoom-safe viewports', function () {
        foreach (['/', '/login', '/register', '/classes', '/lecturers', '/apply'] as $route) {
            $response = $this->get($route);
            $response->assertOk();

            $html = (string) $response->getContent();
            expect($html)->toContain('id="main-content"');
            expect($html)->toContain('href="#main-content"');
            expect($html)->toContain('<h1');
            expect($html)->toContain('overflow-x-hidden');
            expect($html)->not->toContain('user-scalable=no');
            expect($html)->not->toContain('maximum-scale=1');
        }
    });

    it('renders role dashboards and operational screens with accessible navigation, landmarks, and touch targets', function () {
        $admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $admin->assignRole(RoleName::Admin->value);

        $teacher = User::factory()->create(['institution_id' => $this->institution->id, 'status' => 'active']);
        $teacher->assignRole(RoleName::Teacher->value);

        $parent = User::factory()->create(['institution_id' => $this->institution->id, 'status' => 'active']);
        $parent->assignRole(RoleName::Parent->value);

        $student = User::factory()->create(['institution_id' => $this->institution->id, 'status' => 'active']);
        $student->assignRole(RoleName::Student->value);

        $cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $cashier->assignRole(RoleName::Cashier->value);

        $printer = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $printer->assignRole(RoleName::PrintingStaff->value);

        $marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $marshal->assignRole(RoleName::AttendanceMarshal->value);

        $routes = [
            [$admin, '/admin/dashboard'],
            [$admin, '/admin/settings'],
            [$admin, '/notifications'],
            [$teacher, '/teacher/dashboard'],
            [$teacher, '/chat'],
            [$parent, '/parent/dashboard'],
            [$parent, '/parent/activities'],
            [$student, '/student/dashboard'],
            [$cashier, '/cashier/dashboard'],
            [$printer, '/printing/dashboard'],
            [$printer, '/station/printing'],
            [$marshal, '/attendance/dashboard'],
            [$marshal, '/station/attendance'],
        ];

        foreach ($routes as [$user, $route]) {
            $response = $this->actingAs($user)->get($route);
            $response->assertOk();

            $html = (string) $response->getContent();
            expect($html)->toContain('id="main-content"');
            expect($html)->toContain('href="#main-content"');
            expect($html)->toContain('<h1');
            expect($html)->toContain('min-h-[44px]');
            expect($html)->toContain('overflow-x-hidden');
            expect($html)->not->toContain('user-scalable=no');
        }
    });
});
