<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendAssignmentDeadlineRemindersJob;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendAssignmentDeadlineRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'assignments:send-deadline-reminders {--hours=24 : Send reminders for deadlines falling within this many hours}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send idempotent approaching assignment deadline reminders to students and guardians (§12)';

    public function handle(NotificationService $notificationService): int
    {
        $hours = max(1, (int) $this->option('hours'));

        $job = new SendAssignmentDeadlineRemindersJob($hours);
        $summary = $job->handle($notificationService);

        $this->info("Scanned {$summary['assignments_scanned']} assignment(s) and dispatched {$summary['reminders_sent']} deadline reminder(s).");

        return self::SUCCESS;
    }
}
