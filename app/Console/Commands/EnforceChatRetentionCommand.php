<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\EnforceChatRetentionJob;
use App\Services\ChatThreadService;
use Illuminate\Console\Command;

class EnforceChatRetentionCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chat:enforce-retention
                            {--institution= : Limit retention pruning to a specific institution ID}
                            {--days= : Override chat.retention_days window}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Soft-delete expired unflagged private chat messages per institution retention policy (§11, §14)';

    public function handle(ChatThreadService $chatService): int
    {
        $institutionOption = $this->option('institution');
        $institutionId = is_numeric($institutionOption) ? (int) $institutionOption : null;

        $daysOption = $this->option('days');
        $daysOverride = is_numeric($daysOption) ? (int) $daysOption : null;

        $job = new EnforceChatRetentionJob($institutionId, $daysOverride);
        $summary = $job->handle($chatService);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Institutions Evaluated', $summary['institutions']],
                ['Messages Soft-Deleted', $summary['messages_soft_deleted']],
                ['Expired Flagged/Reported Kept', $summary['messages_skipped_flagged']],
                ['Empty Expired Threads Soft-Deleted', $summary['threads_soft_deleted']],
            ]
        );

        return self::SUCCESS;
    }
}
