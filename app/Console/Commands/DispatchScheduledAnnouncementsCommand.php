<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use Illuminate\Console\Command;

class DispatchScheduledAnnouncementsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'announcements:dispatch-scheduled {--institution= : Limit to a specific institution ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch notifications for scheduled announcements whose publish_at time has arrived (§12)';

    public function handle(AnnouncementService $announcementService): int
    {
        $institutionOption = $this->option('institution');
        $institutionId = is_numeric($institutionOption) ? (int) $institutionOption : null;

        $summary = $announcementService->dispatchDueAnnouncements($institutionId);

        $this->info("Scanned {$summary['scanned']} due announcement(s), dispatched {$summary['dispatched']} covering {$summary['recipients']} recipient(s).");

        return self::SUCCESS;
    }
}
