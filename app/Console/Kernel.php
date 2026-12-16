<?php

namespace App\Console;

use App\Console\Scheduling\TalentScheduleRegistrar;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Poll JobVision for job posting updates every 5 minutes
        $schedule->command('jobvision:collect')
            ->everyFiveMinutes()
            ->runInBackground();

        // Poll JobVision for candidate/applications updates every 10 minutes
        $schedule->command('jobvision:collect --applications')
            ->everyTenMinutes()
            ->runInBackground();

        // Proactively refresh the JobVision bearer token before expiry.
        // Runs every 5 minutes; performs only local expiry math, no live HTTP call.
        $schedule->command('jobvision:token:refresh')
            ->everyFiveMinutes()
            ->runInBackground();

        // Send pending assignment notification emails every 5 minutes
        $schedule->command('hr:send-assignment-emails')
            ->everyFiveMinutes()
            ->runInBackground();

        // Queue due interview reminders (24h/1h/15m offsets, config/hr.php)
        // every 5 minutes; each reminder is a queued job that retries on
        // delivery failure (task-wbs-031).
        $schedule->command('hr:send-interview-reminders')
            ->everyFiveMinutes()
            ->runInBackground()
            ->withoutOverlapping();

        // Rebuild chat candidate corpus after applicant crawl
        $schedule->command('chat:index candidates')
            ->everyTenMinutes()
            ->runInBackground();

        // Schedule interview reminders every 15 minutes
        $schedule->command('interviews:schedule-reminders --window=60')
            ->everyFifteenMinutes()
            ->runInBackground();

        // Talent profile ingestion (rate-limited, cached)
        TalentScheduleRegistrar::register($schedule);
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): array
    {
        $this->load(__DIR__.'/Commands');

        return parent::commands() ?? [];
    }
}
