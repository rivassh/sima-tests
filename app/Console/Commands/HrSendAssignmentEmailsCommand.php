<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendAssignmentEmails;
use Illuminate\Console\Command;

/**
 * HrSendAssignmentEmailsCommand
 *
 * Sends FormAssignmentNotification emails for active assignments that
 * have not yet been emailed. Dispatches the SendAssignmentEmails job
 * to the queue so email delivery does not block the CLI process.
 *
 * Usage:
 *   php artisan hr:send-assignment-emails          # Send all pending
 *   php artisan hr:send-assignment-emails --assignment=UUID  # Send one
 */
class HrSendAssignmentEmailsCommand extends Command
{
    protected $signature = 'hr:send-assignment-emails
                            {--assignment= : Send email for a single assignment id}';

    protected $description = 'Send assignment notification emails for pending form assignments';

    public function handle(): int
    {
        $assignmentId = $this->option('assignment');

        if ($assignmentId) {
            $this->info("Dispatching email job for assignment {$assignmentId}...");
            SendAssignmentEmails::dispatch($assignmentId);
        } else {
            $this->info('Dispatching email job for all pending assignments...');
            SendAssignmentEmails::dispatch();
        }

        $this->info('Job dispatched. Check queue worker and logs for delivery status.');

        return self::SUCCESS;
    }
}
