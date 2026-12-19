<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Artisan command to monitor the queue.
 *
 * Shows pending, processing, and failed job counts.
 * Usage: php artisan queue:monitor
 */
class QueueMonitorCommand extends Command
{
    protected $signature = 'queue:monitor';
    protected $description = 'Display queue health and job statistics';

    public function handle(): int
    {
        $pendingCount = DB::table('jobs')->count();
        $failedCount = DB::table('failed_jobs')->count();

        $this->info('Queue Monitor');
        $this->line('------------');
        $this->line("Pending jobs:  {$pendingCount}");
        $this->line("Failed jobs:   {$failedCount}");
        $this->line('Driver: ' . config('queue.default'));
        $this->line('Queue: ' . config('queue.connections.' . config('queue.default') . '.queue', 'default'));

        if ($failedCount > 0) {
            $this->warn("  {$failedCount} failed jobs require attention.");
        }

        return Command::SUCCESS;
    }
}