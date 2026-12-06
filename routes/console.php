<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nursery Module Automated Scheduled Jobs (§6.1, T-4.10)
Schedule::command('nursery:check-video-health')->dailyAt('02:00');
Schedule::command('nursery:send-deadline-reminders --hours=24')->hourly();

// Assignment Approaching Deadline Reminders (§8, §12, T-14.1)
Schedule::command('assignments:send-deadline-reminders --hours=24')->hourly();

// Free-Card Management Review Reminders & Expirations (§5.4, T-7.9)
Schedule::command('free-cards:check-reviews --days=7')->dailyAt('07:00');

// Parent Absence Notifications for Unnotified Absences (§7.4, T-8.5)
Schedule::command('attendance:send-absence-notifications')->dailyAt('19:30');

// Monthly Fee Due Reminders (§7.5, T-9.5)
Schedule::command('fees:send-reminders')->dailyAt('08:30');

// Private Chat Retention Policy Enforcement (§11, §14, T-13.3)
Schedule::command('chat:enforce-retention')->dailyAt('03:00');

// Scheduled Institution/Class/Group Announcements (§12, T-14.2)
Schedule::command('announcements:dispatch-scheduled')->everyFiveMinutes();

// Automated Daily Portal Backups, Retention Cleanup & Health Monitoring (§15, T-15.6)
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:30');
Schedule::command('backup:monitor')->dailyAt('02:30');
