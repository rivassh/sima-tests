<?php

declare(strict_types=1);

namespace App\Console\Scheduling;

use Illuminate\Console\Scheduling\Schedule;

/**
 * Centralizes registration of talent ingestion scheduled tasks.
 *
 * Extracted from the Console Kernel so the schedule can be unit tested in
 * isolation. Existing JobVision schedules are registered by the Kernel and
 * remain unchanged; this only adds the talent profile ingestion job.
 */
class TalentScheduleRegistrar
{
    public static function register(Schedule $schedule): void
    {
        // Ingest pending external talent profiles on a fixed cadence.
        $schedule->command('talent:ingest jobvision --limit=100')
            ->everyFifteenMinutes()
            ->runInBackground();

        // Crawl talent pool (folder 126099) - ~33,000 candidates
        // Run every 30 minutes to avoid rate limits
        $schedule->command('talent:crawl-pool')
            ->everyThirtyMinutes()
            ->runInBackground();
    }
}