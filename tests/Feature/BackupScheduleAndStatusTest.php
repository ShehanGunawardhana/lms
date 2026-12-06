<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Livewire\Admin\BackupStatusManager;
use App\Models\Institution;
use App\Models\User;
use App\Services\BackupStatusService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class BackupScheduleAndStatusTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $superAdmin;

    private User $admin;

    private User $adminNo2Fa;

    private User $teacher;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Cambridge Science Hub',
            'slug' => 'cambridge-hub',
            'code' => 'CSH',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->superAdmin = $this->makeUser('Super Admin', 'super@csh.edu', RoleName::SuperAdmin, true);
        $this->admin = $this->makeUser('Portal Admin', 'admin@csh.edu', RoleName::Admin, true);
        $this->adminNo2Fa = $this->makeUser('No 2FA Admin', 'admin2fa@csh.edu', RoleName::Admin, false);
        $this->teacher = $this->makeUser('Teacher', 'teacher@csh.edu', RoleName::Teacher, true);
        $this->cashier = $this->makeUser('Cashier', 'cashier@csh.edu', RoleName::Cashier, true);
    }

    private function makeUser(string $name, string $email, RoleName $role, bool $with2Fa): User
    {
        $user = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
            'two_factor_secret' => $with2Fa ? 'secret123' : null,
            'two_factor_confirmed_at' => $with2Fa ? now() : null,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    public function test_backup_schedule_registers_clean_run_and_monitor_daily_commands(): void
    {
        $events = app(Schedule::class)->events();
        $commands = [];
        foreach ($events as $event) {
            if (is_string($event->command)) {
                $commands[] = $event->command.' @ '.$event->expression;
            }
        }

        $joined = implode("\n", $commands);
        $this->assertStringContainsString('backup:clean', $joined);
        $this->assertStringContainsString('backup:run', $joined);
        $this->assertStringContainsString('backup:monitor', $joined);
    }

    public function test_backup_status_route_enforces_admin_rbac_and_two_factor(): void
    {
        Storage::fake('backups');

        $this->actingAs($this->admin)
            ->get(route('admin.backups'))
            ->assertOk()
            ->assertSee('Backup Status &amp; Schedule', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.backups'))
            ->assertOk();

        $this->actingAs($this->adminNo2Fa)
            ->get(route('admin.backups'))
            ->assertRedirect();

        $student = $this->makeUser('Student', 'student@csh.edu', RoleName::Student, true);
        $parent = $this->makeUser('Parent', 'parent@csh.edu', RoleName::Parent, true);

        foreach ([$this->teacher, $this->cashier, $student, $parent] as $blocked) {
            $this->actingAs($blocked)
                ->get(route('admin.backups'))
                ->assertForbidden();
        }
    }

    public function test_backup_status_page_reports_health_and_lists_downloadable_archives(): void
    {
        Storage::fake('backups');
        $backupName = (string) config('backup.backup.name', 'EduPortal');

        // Initially no backups exist -> Attention Required
        Livewire::actingAs($this->admin)
            ->test(BackupStatusManager::class)
            ->assertSee('Attention Required')
            ->assertSee('No backups yet');

        // Store a recent non-empty zip archive matching spatie filename convention
        $recentPath = "{$backupName}/2026-12-06-11-30-00.zip";
        Storage::disk('backups')->put($recentPath, str_repeat('ZIPDATA', 128));

        Livewire::actingAs($this->admin)
            ->test(BackupStatusManager::class)
            ->assertSee('Healthy')
            ->assertSee('2026-12-06-11-30-00.zip')
            ->call('downloadArchive', 'backups', $recentPath)
            ->assertFileDownloaded('2026-12-06-11-30-00.zip')
            ->call('deleteArchive', 'backups', $recentPath)
            ->assertSee('No backups yet');

        $this->assertFalse(Storage::disk('backups')->exists($recentPath));
        $this->assertDatabaseHas('activity_log', ['event' => 'backup.downloaded', 'causer_id' => $this->admin->id]);
        $this->assertDatabaseHas('activity_log', ['event' => 'backup.deleted', 'causer_id' => $this->admin->id]);
    }

    public function test_stale_backup_is_flagged_unhealthy_and_traversal_attempts_are_blocked(): void
    {
        Storage::fake('backups');
        $backupName = (string) config('backup.backup.name', 'EduPortal');

        // Backup older than MaximumAgeInDays = 1
        Storage::disk('backups')->put("{$backupName}/2026-12-01-01-30-00.zip", 'stale-archive');

        /** @var BackupStatusService $service */
        $service = app(BackupStatusService::class);
        $summary = $service->getStatusSummary();

        $this->assertFalse($summary['overall_healthy']);
        $this->assertSame(1, $summary['total_archives']);

        $this->expectException(InvalidArgumentException::class);
        $service->downloadArchive('backups', '../../.env', $this->admin);
    }

    public function test_manual_backup_and_cleanup_triggers_execute_and_log_audits(): void
    {
        Storage::fake('backups');

        Artisan::shouldReceive('call')
            ->once()
            ->with('backup:run', ['--disable-notifications' => true, '--only-db' => true])
            ->andReturn(0);

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Backup completed!');

        Artisan::shouldReceive('call')
            ->once()
            ->with('backup:clean', ['--disable-notifications' => true])
            ->andReturn(0);

        Livewire::actingAs($this->admin)
            ->test(BackupStatusManager::class)
            ->call('triggerBackup')
            ->assertSet('lastCommandOutput', 'Backup completed!')
            ->call('triggerCleanup');

        $this->assertDatabaseHas('activity_log', [
            'event' => 'backup.manual_triggered',
            'causer_id' => $this->admin->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'event' => 'backup.cleanup_triggered',
            'causer_id' => $this->admin->id,
        ]);
    }
}
