<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\FreeCardService;
use Illuminate\Console\Command;

class CheckFreeCardReviewsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'free-cards:check-reviews {--days=7 : Days ahead to scan for review dates}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check expired student free cards and send review reminders to administrators (§5.4)';

    /**
     * Execute the console command.
     */
    public function handle(FreeCardService $freeCardService): int
    {
        $days = (int) $this->option('days');
        $this->info("Scanning free cards expiring or due for review within {$days} days...");

        $expiredCount = $freeCardService->checkExpirations();
        $this->line("Marked {$expiredCount} expired free card(s).");

        $remindedCount = $freeCardService->sendReviewReminders($days);
        $this->info("Sent review reminder notifications for {$remindedCount} free card(s).");

        return self::SUCCESS;
    }
}
