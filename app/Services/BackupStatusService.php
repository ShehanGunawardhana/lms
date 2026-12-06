<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\Tasks\Monitor\BackupDestinationStatusFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BackupStatusService
{
    /**
     * Gather real-time spatie/laravel-backup health checks, destination summaries, and archive inventory (§15).
     *
     * @return array{
     *     overall_healthy: bool,
     *     total_archives: int,
     *     total_storage_human: string,
     *     destinations: list<array{
     *         backup_name: string,
     *         disk_name: string,
     *         reachable: bool,
     *         healthy: bool,
     *         health_error: string|null,
     *         backups_count: int,
     *         used_storage_human: string,
     *         newest_backup_at: string|null,
     *         newest_backup_age: string|null
     *     }>,
     *     archives: list<array{
     *         disk: string,
     *         path: string,
     *         filename: string,
     *         date_label: string,
     *         age_human: string,
     *         size_bytes: int,
     *         size_human: string
     *     }>,
     *     schedule: list<array{command: string, frequency: string, purpose: string}>
     * }
     */
    public function getStatusSummary(): array
    {
        $monitors = (array) config('backup.monitor_backups', []);
        $destinations = [];
        $archives = [];
        $overallHealthy = $monitors !== [];
        $totalBytes = 0.0;
        $seenArchives = [];

        foreach ($monitors as $monitor) {
            if (! is_array($monitor)) {
                continue;
            }

            /** @var array<string> $disks */
            $disks = array_values(array_map('strval', (array) ($monitor['disks'] ?? [])));
            /** @var array<class-string|int, array<string, mixed>> $healthChecks */
            $healthChecks = (array) ($monitor['health_checks'] ?? []);

            $statuses = BackupDestinationStatusFactory::createForSingleMonitor([
                'name' => (string) ($monitor['name'] ?? config('backup.backup.name', 'EduPortal')),
                'disks' => $disks,
                'healthChecks' => $healthChecks,
            ]);

            foreach ($statuses as $status) {
                $dest = $status->backupDestination();
                $reachable = $dest->isReachable();
                $healthy = $status->isHealthy();
                $failure = $status->getHealthCheckFailure();

                if (! $healthy || ! $reachable) {
                    $overallHealthy = false;
                }

                $backups = $dest->backups();
                $newest = $dest->newestBackup();
                $usedBytes = $dest->usedStorage();
                $totalBytes += $usedBytes;

                $destinations[] = [
                    'backup_name' => $dest->backupName(),
                    'disk_name' => $dest->diskName(),
                    'reachable' => $reachable,
                    'healthy' => $healthy,
                    'health_error' => $failure !== null ? $failure->exception()->getMessage() : null,
                    'backups_count' => $backups->count(),
                    'used_storage_human' => $this->formatBytes($usedBytes),
                    'newest_backup_at' => $newest !== null ? $newest->date()->format('Y-m-d H:i:s') : null,
                    'newest_backup_age' => $newest !== null ? $newest->date()->diffForHumans() : null,
                ];

                /** @var Backup $backup */
                foreach ($backups as $backup) {
                    $key = $dest->diskName().'::'.$backup->path();
                    if (isset($seenArchives[$key])) {
                        continue;
                    }
                    $seenArchives[$key] = true;

                    $bytes = (int) round($backup->sizeInBytes());
                    $archives[] = [
                        'disk' => $dest->diskName(),
                        'path' => $backup->path(),
                        'filename' => basename($backup->path()),
                        'date_label' => $backup->date()->format('Y-m-d H:i:s'),
                        'age_human' => $backup->date()->diffForHumans(),
                        'size_bytes' => $bytes,
                        'size_human' => $this->formatBytes((float) $bytes),
                    ];
                }
            }
        }

        usort($archives, static fn (array $a, array $b): int => strcmp($b['date_label'], $a['date_label']));

        return [
            'overall_healthy' => $overallHealthy,
            'total_archives' => count($archives),
            'total_storage_human' => $this->formatBytes($totalBytes),
            'destinations' => $destinations,
            'archives' => $archives,
            'schedule' => [
                [
                    'command' => 'backup:clean',
                    'frequency' => (string) __('Daily at 01:00'),
                    'purpose' => (string) __('Enforce retention policy and prune aged backup archives'),
                ],
                [
                    'command' => 'backup:run',
                    'frequency' => (string) __('Daily at 01:30'),
                    'purpose' => (string) __('Create compressed database and application archive'),
                ],
                [
                    'command' => 'backup:monitor',
                    'frequency' => (string) __('Daily at 02:30'),
                    'purpose' => (string) __('Verify backup age & storage health checks'),
                ],
            ],
        ];
    }

    /**
     * Trigger a manual backup execution via Artisan and log the action (§14, §15).
     *
     * @return array{success: bool, message: string, output: string}
     */
    public function runManualBackup(User $actor, bool $databaseOnly = true): array
    {
        $options = ['--disable-notifications' => true];
        if ($databaseOnly) {
            $options['--only-db'] = true;
        }

        try {
            $exitCode = Artisan::call('backup:run', $options);
            $output = trim(Artisan::output());
            $success = $exitCode === 0;

            activity()
                ->causedBy($actor)
                ->withProperties([
                    'institution_id' => $actor->institution_id,
                    'database_only' => $databaseOnly,
                    'exit_code' => $exitCode,
                ])
                ->event('backup.manual_triggered')
                ->log($success
                    ? __('Manual backup executed successfully.')
                    : __('Manual backup finished with errors.'));

            return [
                'success' => $success,
                'message' => $success
                    ? __('Backup completed successfully.')
                    : __('Backup failed. Check output details below.'),
                'output' => $output,
            ];
        } catch (Throwable $e) {
            activity()
                ->causedBy($actor)
                ->withProperties([
                    'institution_id' => $actor->institution_id,
                    'error' => $e->getMessage(),
                ])
                ->event('backup.manual_failed')
                ->log('Manual backup failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => __('Backup error: :msg', ['msg' => $e->getMessage()]),
                'output' => $e->getMessage(),
            ];
        }
    }

    /**
     * Run backup retention cleanup (`backup:clean`) and log the action.
     *
     * @return array{success: bool, message: string}
     */
    public function runCleanup(User $actor): array
    {
        try {
            $exitCode = Artisan::call('backup:clean', ['--disable-notifications' => true]);
            $success = $exitCode === 0;

            activity()
                ->causedBy($actor)
                ->withProperties([
                    'institution_id' => $actor->institution_id,
                    'exit_code' => $exitCode,
                ])
                ->event('backup.cleanup_triggered')
                ->log('Backup retention cleanup executed.');

            return [
                'success' => $success,
                'message' => $success
                    ? __('Backup retention cleanup completed.')
                    : __('Backup cleanup finished with non-zero status.'),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => __('Cleanup error: :msg', ['msg' => $e->getMessage()]),
            ];
        }
    }

    /**
     * Download a verified backup archive after disk and path-traversal validation.
     */
    public function downloadArchive(string $diskName, string $path, User $actor): StreamedResponse
    {
        $this->assertValidArchiveTarget($diskName, $path);

        activity()
            ->causedBy($actor)
            ->withProperties([
                'institution_id' => $actor->institution_id,
                'disk' => $diskName,
                'path' => $path,
            ])
            ->event('backup.downloaded')
            ->log("Downloaded backup archive {$path}");

        return Storage::disk($diskName)->download($path, basename($path), [
            'Content-Type' => 'application/zip',
        ]);
    }

    /**
     * Delete a verified backup archive from disk and record an audit entry.
     */
    public function deleteArchive(string $diskName, string $path, User $actor): bool
    {
        $this->assertValidArchiveTarget($diskName, $path);

        $deleted = Storage::disk($diskName)->delete($path);

        if ($deleted) {
            activity()
                ->causedBy($actor)
                ->withProperties([
                    'institution_id' => $actor->institution_id,
                    'disk' => $diskName,
                    'path' => $path,
                ])
                ->event('backup.deleted')
                ->log("Deleted backup archive {$path}");
        }

        return $deleted;
    }

    private function assertValidArchiveTarget(string $diskName, string $path): void
    {
        $allowedDisks = array_values(array_map('strval', (array) config('backup.backup.destination.disks', [])));
        foreach ((array) config('backup.monitor_backups', []) as $monitor) {
            if (is_array($monitor)) {
                foreach ((array) ($monitor['disks'] ?? []) as $d) {
                    $allowedDisks[] = (string) $d;
                }
            }
        }
        $allowedDisks = array_values(array_unique($allowedDisks));

        if (! in_array($diskName, $allowedDisks, true)) {
            throw new InvalidArgumentException((string) __('Invalid backup storage disk.'));
        }

        if (
            $path === ''
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || ! str_ends_with(strtolower($path), '.zip')
        ) {
            throw new InvalidArgumentException((string) __('Invalid backup archive path.'));
        }

        $allowedNames = [(string) config('backup.backup.name', 'EduPortal')];
        foreach ((array) config('backup.monitor_backups', []) as $monitor) {
            if (is_array($monitor) && ! empty($monitor['name'])) {
                $allowedNames[] = (string) $monitor['name'];
            }
        }

        $matchesPrefix = false;
        foreach (array_unique($allowedNames) as $name) {
            if (str_starts_with($path, $name.'/')) {
                $matchesPrefix = true;
                break;
            }
        }

        if (! $matchesPrefix || ! Storage::disk($diskName)->exists($path)) {
            throw new InvalidArgumentException((string) __('Backup archive could not be found.'));
        }
    }

    private function formatBytes(float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2).' '.$units[$power];
    }
}
