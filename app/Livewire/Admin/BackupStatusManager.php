<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\BackupStatusService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class BackupStatusManager extends Component
{
    public bool $databaseOnly = true;

    public ?string $lastCommandOutput = null;

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            abort(403, __('Backup management and status are restricted to administrators.'));
        }
    }

    public function triggerBackup(BackupStatusService $backups): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        $result = $backups->runManualBackup($actor, $this->databaseOnly);

        $this->lastCommandOutput = $result['output'];
        session()->flash($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function triggerCleanup(BackupStatusService $backups): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        $result = $backups->runCleanup($actor);

        session()->flash($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function downloadArchive(string $disk, string $path, BackupStatusService $backups): StreamedResponse
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return $backups->downloadArchive($disk, $path, $actor);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    public function deleteArchive(string $disk, string $path, BackupStatusService $backups): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $deleted = $backups->deleteArchive($disk, $path, $actor);
            session()->flash(
                $deleted ? 'success' : 'error',
                $deleted ? __('Backup archive deleted.') : __('Unable to delete backup archive.'),
            );
        } catch (InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render(BackupStatusService $backups): View
    {
        return view('livewire.admin.backup-status-manager', [
            'status' => $backups->getStatusSummary(),
        ]);
    }
}
