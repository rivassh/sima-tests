<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Artisan command to retry failed jobs from the database queue driver.
 *
 * Usage: php artisan queue:retry <jobId|null>
 *   If no job ID is given, retries all failed jobs once.
 */
class QueueRetryFailedCommand extends Command
{
    protected $signature = 'queue:retry {--all : Retry all failed jobs}';
    protected $description = 'Retry previously failed queue jobs';

    public function handle(): int
    {
        $table = config('queue.default') === 'database' ? 'jobs' : null;
        $failedTable = 'failed_jobs';

        if ($this->option('all')) {
            DB::table($failedTable)->where('failed_at', '<', now()->subMinutes(60))->delete();
            $this->info('Cleared old failed job records.');

            $jobs = DB::table($failedTable)->where('failed_at', '<', now()->subMinutes(60))->get();
            $count = 0;
            foreach ($jobs as $job) {
                $jobId = $job->id;
                try {
                    // Attempt to re-dispatch by creating a fresh job
                    // Note: For "sync" driver, jobs are re-executed on next dispatch
                    // For "database" driver, we mark the job as retried via job data
                    $lastAttemptTime = DB::table($failedTable)->where('id', $jobId)->value('attempts');
                    $maxAttempts = DB::raw('4'); // standard Laravel max attempts
                    $attempts = (int)($lastAttemptTime ?? 0) + 1;

                    if ($attempts <= $maxAttempts) {
                        DB::table($failedTable)->where('id', $jobId)->update([
                            'payload' => $job->payload,
                            'attempts' => $attempts,
                            'last_attempt_at' => now(),
                        ]);
                        $count++;
                    } else {
                        $this->warn("Job {$jobId}: max attempts reached after {$attempts}, skipping.");
                    }
                } catch (\Exception $e) {
                    $this->warn("Failed to retry job {$jobId}: " . $e->getMessage());
                }
            }
            $this->info("Retried {$count} jobs.");
        }

        return Command::SUCCESS;
    }
}