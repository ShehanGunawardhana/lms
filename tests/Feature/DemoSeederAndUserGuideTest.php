<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\Batch;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\Receipt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('DemoDataSeeder (T-16.6)', function () {
    it('seeds realistic demo accounts, academics, passes, materials, finance, and attendance idempotently', function () {
        $this->seed(DemoDataSeeder::class);
        // Running a second time must remain clean and idempotent
        $this->seed(DemoDataSeeder::class);

        expect(Institution::where('slug', 'premier-academy')->count())->toBe(1);
        expect(AcademicYear::where('code', '2026-AY')->count())->toBe(1);
        expect(Term::where('name', 'Term 1')->count())->toBe(1);
        expect(Batch::where('code', 'BATCH-2026-A')->count())->toBe(1);
        expect(SchoolClass::count())->toBe(2);
        expect(ClassSession::count())->toBeGreaterThanOrEqual(1);
        expect(Student::count())->toBe(2);
        expect(Activity::count())->toBe(1);
        expect(LearningMaterial::count())->toBe(2);
        expect(Assignment::count())->toBe(1);
        expect(Quiz::count())->toBe(1);
        expect(Payment::count())->toBe(2);
        expect(Receipt::count())->toBe(1);
        expect(AttendanceRecord::count())->toBe(1);
        expect(Announcement::count())->toBe(1);

        $expectedUsers = [
            ['superadmin@portal.local', RoleName::SuperAdmin],
            ['admin@portal.local', RoleName::Admin],
            ['teacher@portal.local', RoleName::Teacher],
            ['lecturer@portal.local', RoleName::Teacher],
            ['parent@portal.local', RoleName::Parent],
            ['student@portal.local', RoleName::Student],
            ['cashier@portal.local', RoleName::Cashier],
            ['printing@portal.local', RoleName::PrintingStaff],
            ['marshal@portal.local', RoleName::AttendanceMarshal],
        ];

        foreach ($expectedUsers as [$email, $role]) {
            $user = User::where('email', $email)->first();
            expect($user)->not->toBeNull();
            expect($user->hasRole($role->value))->toBeTrue();
        }
    });

    it('lets every seeded role authenticate and open its role dashboard cleanly', function () {
        $this->seed(DemoDataSeeder::class);

        $checks = [
            ['superadmin@portal.local', '/admin/dashboard', false],
            ['admin@portal.local', '/admin/dashboard', true],
            ['teacher@portal.local', '/teacher/dashboard', true],
            ['parent@portal.local', '/parent/dashboard', true],
            ['student@portal.local', '/student/dashboard', true],
            ['cashier@portal.local', '/cashier/dashboard', true],
            ['printing@portal.local', '/printing/dashboard', true],
            ['marshal@portal.local', '/attendance/dashboard', true],
        ];

        foreach ($checks as [$email, $route, $expectOk]) {
            $user = User::where('email', $email)->firstOrFail();
            $response = $this->actingAs($user)->get($route);

            if ($expectOk) {
                $response->assertOk();
            } else {
                // SuperAdminSeeder intentionally leaves 2FA unset until first setup
                expect($response->status())->toBeIn([200, 302]);
            }
        }
    });
});

describe('Per-Role User Guide Documentation (T-16.6)', function () {
    it('provides docs/USER_GUIDE.md covering all eight portal roles and demo seeder instructions', function () {
        $guidePath = base_path('docs/USER_GUIDE.md');
        expect(file_exists($guidePath))->toBeTrue();

        $contents = file_get_contents($guidePath) ?: '';

        expect($contents)
            ->toContain('DemoDataSeeder')
            ->toContain('Super Admin')
            ->toContain('Admin / Office Staff')
            ->toContain('Teacher / Lecturer')
            ->toContain('Parent / Guardian')
            ->toContain('Student')
            ->toContain('Cashier')
            ->toContain('Printing Staff')
            ->toContain('Attendance Marshal');
    });
});
