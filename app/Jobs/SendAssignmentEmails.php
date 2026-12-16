<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Notifications\HR\FormAssignmentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * SendAssignmentEmails
 *
 * Queued job that sends FormAssignmentNotification emails to all users
 * assigned to active form assignments that have not yet been emailed.
 * Marks each assignment with email_sent_at after successful delivery so
 * the same assignment is not emailed twice.
 */
class SendAssignmentEmails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public ?string $assignmentId = null
    ) {}

    public function handle(): void
    {
        $query = FormAssignment::query()
            ->where('status', FormAssignment::STATUS_ACTIVE)
            ->whereNull('email_sent_at')
            ->with(['creator']);

        if ($this->assignmentId) {
            $query->where('id', $this->assignmentId);
        }

        $assignments = $query->get();

        $sent = 0;
        $skipped = 0;

        foreach ($assignments as $assignment) {
            $recipients = $this->resolveRecipients($assignment);

            if ($recipients->isEmpty()) {
                $assignment->update(['email_sent_at' => now()]);
                $skipped++;

                continue;
            }

            try {
                Notification::send($recipients, new FormAssignmentNotification($assignment));

                $assignment->update(['email_sent_at' => now()]);

                Log::info('SendAssignmentEmails: Sent', [
                    'assignment_id' => $assignment->id,
                    'assignment_title' => $assignment->title,
                    'recipient_count' => $recipients->count(),
                ]);

                $sent++;
            } catch (\Throwable $e) {
                Log::error('SendAssignmentEmails: Failed', [
                    'assignment_id' => $assignment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('SendAssignmentEmails: Complete', [
            'sent' => $sent,
            'skipped' => $skipped,
            'total' => $assignments->count(),
        ]);
    }

    /**
     * Resolve the users who should receive the assignment email.
     */
    protected function resolveRecipients(FormAssignment $assignment): Collection
    {
        $ids = $assignment->assigned_to_ids;

        if (! is_array($ids)) {
            $ids = [];
        }

        switch ($assignment->assigned_to_type) {
            case FormAssignment::ASSIGNEE_USER:
                return User::query()->whereIn('id', $ids)->get();

            case FormAssignment::ASSIGNEE_DEPARTMENT:
                return User::query()
                    ->whereIn('id', $ids)
                    ->orWhere(function ($q) use ($ids) {
                        $q->whereIn('department_id', $ids);
                    })
                    ->get();

            case FormAssignment::ASSIGNEE_ROLE:
                return User::query()->whereIn('id', $ids)->get();

            default:
                return collect();
        }
    }
}
