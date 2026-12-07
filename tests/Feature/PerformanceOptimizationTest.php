<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Jobs\CheckActivityVideosHealthJob;
use App\Jobs\EnforceChatRetentionJob;
use App\Jobs\ScanFileAsset;
use App\Jobs\SendActivityDeadlineRemindersJob;
use App\Jobs\SendAssignmentDeadlineRemindersJob;
use App\Models\ClassSession;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\NotificationTemplate;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GenericPortalNotification;
use App\Services\FeeCalculationService;
use App\Services\InstitutionContext;
use App\Services\NotificationTemplateService;
use App\Services\PrintService;
use App\Services\QrService;
use App\Services\SettingsService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->institution = Institution::create([
        'name' => 'Perf Academy',
        'slug' => 'perf-academy',
        'type' => 'institute',
        'timezone' => 'UTC',
        'locale' => 'en',
        'status' => 'active',
    ]);
    app(InstitutionContext::class)->set($this->institution);
});

afterEach(function () {
    Carbon::setTestNow();
    DB::disableQueryLog();
});

describe('Database Performance Indexes (T-16.3)', function () {
    it('creates composite performance indexes on hot operational tables', function () {
        expect(Schema::hasIndex('enrollments', 'enrollments_inst_class_status_idx'))->toBeTrue();
        expect(Schema::hasIndex('enrollments', 'enrollments_inst_student_status_idx'))->toBeTrue();
        expect(Schema::hasIndex('class_sessions', 'class_sessions_inst_class_date_status_idx'))->toBeTrue();
        expect(Schema::hasIndex('attendance_records', 'attendance_records_inst_scanned_idx'))->toBeTrue();
        expect(Schema::hasIndex('learning_materials', 'lm_inst_class_print_month_idx'))->toBeTrue();
        expect(Schema::hasIndex('notifications', 'notifications_notifiable_read_created_idx'))->toBeTrue();

        $activityConn = config('activitylog.database_connection');
        $activityTable = config('activitylog.table_name', 'activity_log');
        expect(Schema::connection($activityConn)->hasIndex($activityTable, 'activity_log_event_created_idx'))->toBeTrue();
    });
});

describe('Settings, Timezone, and Template Caching (T-16.3)', function () {
    it('caches institution settings per institution and invalidates immediately on update', function () {
        Cache::flush();

        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'attendance.window_before_min',
            'value' => '45',
            'type' => 'integer',
        ]);

        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        expect($settings->getForInstitution($this->institution->id, 'attendance.window_before_min', 30))->toBe(45);
        expect($settings->getForInstitution($this->institution->id, 'attendance.window_after_min', 30))->toBe(30);
        expect($settings->getForInstitution($this->institution->id, 'attendance.late_after_min', 15))->toBe(15);

        $firstPassQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'from "settings"') || str_contains(strtolower($q['query']), 'from `settings`'))
            ->count();

        expect($firstPassQueries)->toBe(1);

        DB::flushQueryLog();
        expect($settings->getForInstitution($this->institution->id, 'attendance.window_before_min', 30))->toBe(45);
        expect($settings->getForInstitution($this->institution->id, 'attendance.late_after_min', 15))->toBe(15);

        $secondPassQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'from "settings"') || str_contains(strtolower($q['query']), 'from `settings`'))
            ->count();

        expect($secondPassQueries)->toBe(0);

        // Updating via SettingsService::set invalidates cache immediately
        $settings->set('attendance.window_before_min', 25, 'integer');
        expect($settings->getForInstitution($this->institution->id, 'attendance.window_before_min', 30))->toBe(25);
    });

    it('caches institution timezone and invalidates on institution save', function () {
        Cache::flush();

        /** @var FeeCalculationService $fees */
        $fees = app(FeeCalculationService::class);

        expect($fees->resolveInstitutionTimezone($this->institution->id))->toBe('UTC');

        $this->institution->update(['timezone' => 'Asia/Colombo']);

        expect($fees->resolveInstitutionTimezone($this->institution->id))->toBe('Asia/Colombo');
    });

    it('caches notification template lookups across multiple recipients and flushes on update', function () {
        Cache::flush();

        $admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'locale' => 'en',
        ]);
        $admin->assignRole(RoleName::Admin->value);

        NotificationTemplate::create([
            'institution_id' => $this->institution->id,
            'event_type' => 'announcement',
            'locale' => 'en',
            'subject_template' => '[Cached] {{title}}',
            'body_template' => '{{institution_name}}: {{message}}',
            'sms_template' => '{{title}}',
            'is_active' => true,
            'updated_by' => $admin->id,
        ]);

        $recipients = User::factory()->count(5)->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'locale' => 'en',
        ]);

        /** @var NotificationTemplateService $templates */
        $templates = app(NotificationTemplateService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($recipients as $recipient) {
            $rendered = $templates->renderForUser($recipient, 'announcement', 'Term Notice', 'Bring lab notebooks.');
            expect($rendered['title'])->toBe('[Cached] Term Notice');
        }

        $templateQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'notification_templates'))
            ->count();

        expect($templateQueries)->toBeLessThanOrEqual(1);

        $templates->saveTemplate(
            actor: $admin,
            institutionId: $this->institution->id,
            eventType: 'announcement',
            locale: 'en',
            subjectTemplate: '[Fresh] {{title}}',
            bodyTemplate: '{{message}}',
        );

        $updated = $templates->renderForUser($recipients->first(), 'announcement', 'Term Notice', 'Updated body.');
        expect($updated['title'])->toBe('[Fresh] Term Notice');
    });
});

describe('Sub-Second Scan Performance & Bounded Queries (T-16.3)', function () {
    it('processes attendance scans in well under 1 second with bounded queries', function () {
        $marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $marshal->assignRole(RoleName::AttendanceMarshal->value);

        $teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $teacher->assignRole(RoleName::Teacher->value);

        $student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'PRF-26-0001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
            'registered_by' => $marshal->id,
            'registered_at' => now(),
        ]);

        $schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $teacher->id,
            'title' => 'Analytical Engine Theory',
            'fee_amount' => 0,
            'status' => 'active',
        ]);

        $student->classes()->attach($schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $schoolClass->id,
            'title' => 'Morning Lecture',
            'date' => '2026-12-01',
            'starts_at' => '10:00:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);

        $tokenResult = app(QrService::class)->generateToken($student, $marshal);
        $payload = $tokenResult['payload'];

        // Warm settings/timezone cache once
        app(SettingsService::class)->getForInstitution($this->institution->id, 'attendance.window_before_min', 30);
        app(FeeCalculationService::class)->resolveInstitutionTimezone($this->institution->id);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $startedAt = microtime(true);
        $response = $this->actingAs($marshal)->postJson(route('station.attendance.scan'), [
            'payload' => $payload,
            'station' => 'main-gate',
        ]);
        $elapsedSeconds = microtime(true) - $startedAt;

        $response->assertOk()->assertJson(['ok' => true, 'result' => 'ok']);
        expect($elapsedSeconds)->toBeLessThan(1.0);

        $settingsQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'from "settings"') || str_contains(strtolower($q['query']), 'from `settings`'))
            ->count();

        expect($settingsQueries)->toBe(0);
    });

    it('resolves printing counter eligibility across many printable materials in under 1 second without N+1 queries', function () {
        $admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $admin->assignRole(RoleName::Admin->value);

        $teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $teacher->assignRole(RoleName::Teacher->value);

        $student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'PRF-26-0002',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-12-09',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
            'registered_by' => $admin->id,
            'registered_at' => now(),
        ]);

        $schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $teacher->id,
            'title' => 'Compiler Construction',
            'fee_amount' => 0,
            'status' => 'active',
        ]);

        $student->classes()->attach($schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        for ($i = 1; $i <= 25; $i++) {
            LearningMaterial::create([
                'institution_id' => $this->institution->id,
                'class_id' => $schoolClass->id,
                'title' => "Printable Sheet #{$i}",
                'kind' => 'note',
                'content' => 'Notes body',
                'is_printable' => true,
                'is_downloadable' => true,
                'month' => '2026-12-01',
                'sort' => $i,
                'created_by' => $teacher->id,
            ]);
        }

        $payload = app(QrService::class)->generateToken($student, $admin)['payload'];

        // Warm caches
        app(FeeCalculationService::class)->resolveInstitutionTimezone($this->institution->id);
        app(SettingsService::class)->getForInstitution($this->institution->id, 'printing.max_per_material_per_month', 1);

        /** @var PrintService $printService */
        $printService = app(PrintService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $startedAt = microtime(true);
        $counterResult = $printService->resolveStudentCounterScan($payload, $this->institution->id);
        $elapsedSeconds = microtime(true) - $startedAt;

        expect($counterResult['ok'])->toBeTrue();
        expect($counterResult['materials'])->toHaveCount(25);
        expect($elapsedSeconds)->toBeLessThan(1.0);
        // Constant query count independent of having 25 materials (well under 20 queries)
        expect(count(DB::getQueryLog()))->toBeLessThan(20);
    });
});

describe('Queue & Job Tuning Configuration (T-16.3)', function () {
    it('configures after_commit, retry_after, backoff, and queue routing across workers and jobs', function () {
        expect(config('queue.connections.database.after_commit'))->toBeTrue();
        expect(config('queue.connections.database.retry_after'))->toBeGreaterThanOrEqual(120);
        expect(config('queue.connections.redis.after_commit'))->toBeTrue();
        expect(config('queue.connections.redis.block_for'))->toBe(5);

        $fileAsset = new FileAsset([
            'institution_id' => $this->institution->id,
            'uuid' => (string) Str::uuid(),
            'disk' => 'private',
            'path' => 'docs/sample.pdf',
            'original_name' => 'sample.pdf',
            'mime_verified' => 'application/pdf',
            'size' => 1024,
            'hash_sha256' => hash('sha256', 'sample'),
            'kind' => 'document',
            'extension' => 'pdf',
            'scan_status' => 'pending',
        ]);

        $scanJob = new ScanFileAsset($fileAsset);
        expect($scanJob->tries)->toBe(3);
        expect($scanJob->backoff)->toBe([10, 30, 90]);
        expect($scanJob->timeout)->toBe(60);
        expect($scanJob->afterCommit)->toBeTrue();

        $assignmentJob = new SendAssignmentDeadlineRemindersJob;
        expect($assignmentJob->tries)->toBe(3);
        expect($assignmentJob->backoff)->toBe([30, 120, 300]);

        $activityJob = new SendActivityDeadlineRemindersJob;
        expect($activityJob->tries)->toBe(3);
        expect($activityJob->backoff)->toBe([30, 120, 300]);

        $videoHealthJob = new CheckActivityVideosHealthJob;
        expect($videoHealthJob->tries)->toBe(2);
        expect($videoHealthJob->backoff)->toBe([60, 180]);

        $retentionJob = new EnforceChatRetentionJob;
        expect($retentionJob->tries)->toBe(2);
        expect($retentionJob->backoff)->toBe([60, 180]);

        $notification = new GenericPortalNotification('Hello', 'Body');
        expect($notification->tries)->toBe(3);
        expect($notification->backoff())->toBe([15, 60, 180]);
        expect($notification->timeout)->toBe(60);
        expect($notification->afterCommit)->toBeTrue();
    });
});
