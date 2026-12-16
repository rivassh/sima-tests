<?php

namespace App\Jobs;

use App\Models\Interview;
use App\Notifications\InterviewReminderNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class InterviewReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 60;

    public function __construct(
        public int $interviewId,
        public string $reminderType = 'default'
    ) {}

    public function handle(): void
    {
        $interview = Interview::find($this->interviewId);

        if (! $interview) {
            Log::warning('Interview not found for reminder', ['interview_id' => $this->interviewId]);

            return;
        }

        if (! $interview->reminders_enabled) {
            Log::info('Reminders disabled for interview', ['interview_id' => $interview->id]);

            return;
        }

        if (! $interview->isScheduled() || ! $interview->isUpcoming()) {
            Log::info('Interview not scheduled or not upcoming, skipping reminder', [
                'interview_id' => $interview->id,
                'status' => $interview->status,
            ]);

            return;
        }

        try {
            $candidate = $interview->candidate;

            if (! $candidate || ! $candidate->email) {
                Log::warning('Candidate or email not found for interview', ['interview_id' => $interview->id]);

                return;
            }

            $candidate->notify(new InterviewReminderNotification($interview, $this->reminderType));

            $interview->incrementReminderAttempts();
            $interview->save();

            Log::info('Interview reminder sent successfully', [
                'interview_id' => $interview->id,
                'candidate_email' => $candidate->email,
                'reminder_type' => $this->reminderType,
                'attempts' => $interview->reminder_attempts,
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to send interview reminder', [
                'interview_id' => $this->interviewId,
                'error' => $e->getMessage(),
                'attempt' => $this->attempts(),
            ]);

            if ($this->attempts() >= $this->tries) {
                Log::critical('Interview reminder permanently failed after retries', [
                    'interview_id' => $this->interviewId,
                    'error' => $e->getMessage(),
                ]);
            }

            throw $e;
        }
    }

    public function retryUntil(): \DateTime
    {
        return now()->addMinutes(30);
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('InterviewReminderJob failed permanently', [
            'interview_id' => $this->interviewId,
            'reminder_type' => $this->reminderType,
            'error' => $exception->getMessage(),
        ]);
    }
}
