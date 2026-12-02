<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\FeeReminderService;
use Illuminate\Console\Command;

class SendFeeRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fees:send-reminders
                            {--month= : Billing month to target (YYYY-MM); defaults to current month per institution}
                            {--institution= : Limit execution to a single institution ID}
                            {--days= : Override fees.reminder_days_before window}
                            {--force : Send reminders immediately even outside the pre-due window or previously notified}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch idempotent monthly fee due reminders to students and guardians (§7.5)';

    public function handle(FeeReminderService $reminderService): int
    {
        $monthOption = $this->option('month');
        $month = is_string($monthOption) && trim($monthOption) !== '' ? trim($monthOption) : null;

        $institutionOption = $this->option('institution');
        $institutionId = is_numeric($institutionOption) ? (int) $institutionOption : null;

        $daysOption = $this->option('days');
        $daysBefore = is_numeric($daysOption) ? (int) $daysOption : null;

        $force = (bool) $this->option('force');
        $respectWindow = $month === null && ! $force;

        $institutions = Institution::query()
            ->when($institutionId !== null, fn ($q) => $q->where('id', $institutionId))
            ->get();

        $totalSlots = 0;
        $totalRecipients = 0;

        foreach ($institutions as $institution) {
            $result = $reminderService->sendRemindersForInstitution(
                institutionId: $institution->id,
                month: $month,
                reminderType: 'due_reminder',
                respectWindow: $respectWindow,
                daysBeforeOverride: $daysBefore,
                force: $force,
            );

            $totalSlots += $result['slots_notified'];
            $totalRecipients += $result['recipients_notified'];
        }

        $this->info("Dispatched {$totalRecipients} fee reminder notification(s) covering {$totalSlots} unpaid/rejected enrollment(s) across {$institutions->count()} institution(s).");

        return self::SUCCESS;
    }
}
