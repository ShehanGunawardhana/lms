<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\AttendanceReportService;
use Illuminate\Console\Command;

class SendAbsenceNotificationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:send-absence-notifications
                            {--date= : Limit alerts to a specific session date (Y-m-d)}
                            {--institution= : Limit execution to a single institution ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch idempotent parent absence alerts for unnotified absent attendance records (§7.4)';

    public function handle(AttendanceReportService $reportService): int
    {
        $dateOption = $this->option('date');
        $date = is_string($dateOption) && trim($dateOption) !== '' ? trim($dateOption) : null;

        $institutionOption = $this->option('institution');
        $institutionId = is_numeric($institutionOption) ? (int) $institutionOption : null;

        $institutions = Institution::query()
            ->when($institutionId !== null, fn ($q) => $q->where('id', $institutionId))
            ->get();

        $totalRecords = 0;
        $totalGuardians = 0;

        foreach ($institutions as $institution) {
            $result = $reportService->dispatchAbsenceNotifications(
                institutionId: $institution->id,
                fromDate: $date,
                toDate: $date ?? now()->toDateString(),
            );

            $totalRecords += $result['records_processed'];
            $totalGuardians += $result['guardians_notified'];
        }

        $this->info("Processed {$totalRecords} unnotified absent record(s) across {$institutions->count()} institution(s); dispatched {$totalGuardians} guardian alert(s).");

        return self::SUCCESS;
    }
}
