<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Talent\Scheduling\InterviewReminderService;
use Illuminate\Console\Command;

/**
 * SendInterviewRemindersCommand (task-wbs-031)
 *
 * Scans for interviews due a reminder (all configured offsets from
 * config/hr.php — default 24h, 1h, 15m before the interview) and pushes
 * one SendInterviewReminder job per due pair onto the queue. Jobs retry
 * on delivery failure; already-sent reminders are never re-queued.
 * Registered in the scheduler every 5 minutes (app/Console/Kernel.php).
 *
 * Usage:
 *   php artisan hr:send-interview-reminders                  # queue all due
 *   php artisan hr:send-interview-reminders --offset=60      # queue one offset
 *   php artisan hr:send-interview-reminders --offset=60 --sync  # send now, no queue
 */
class SendInterviewRemindersCommand extends Command
{
    protected $signature = 'hr:send-interview-reminders
                            {--offset= : Only process this offset in minutes}
                            {--sync : Send synchronously instead of queueing jobs}';

    protected $description = 'Queue (or send) interview reminders that are due at the configured offsets';

    public function handle(InterviewReminderService $service): int
    {
        if (! $service->enabled()) {
            $this->warn('Interview reminders are disabled (hr.interview_reminders.enabled).');

            return self::SUCCESS;
        }

        $offsetOption = $this->option('offset');
        $offset = $offsetOption === null ? null : (int) $offsetOption;

        if ($offset !== null && $offset <= 0) {
            $this->error('The --offset option must be a positive number of minutes.');

            return self::INVALID;
        }

        $offsets = $offset !== null ? [$offset] : $service->offsets();
        $sync = (bool) $this->option('sync');

        foreach ($offsets as $oneOffset) {
            if ($sync) {
                $sent = $service->sendAllDue($oneOffset);
                $this->info("Sent {$sent} interview reminder(s) for {$oneOffset}-minute offset.");
            } else {
                $dispatched = $service->queueDueReminders($oneOffset);
                $this->info("Queued {$dispatched} interview reminder job(s) for {$oneOffset}-minute offset.");
            }
        }

        return self::SUCCESS;
    }
}
