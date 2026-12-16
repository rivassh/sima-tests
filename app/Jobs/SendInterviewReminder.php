<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Interview;
use App\Services\Talent\Scheduling\InterviewReminderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * SendInterviewReminder (task-wbs-031)
 *
 * Queued pipeline job for a single interview reminder at one offset.
 * Delivery failures propagate so the queue retries this reminder with
 * backoff (3 tries) instead of dropping it; the service writes the
 * interview_reminders row only after successful delivery, and is
 * idempotent per (interview, offset), so a retry never double-sends.
 */
class SendInterviewReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public string $interviewId,
        public int $offsetMinutes
    ) {}

    /**
     * @return list<int> Seconds to wait before retry 1, 2, 3.
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $interview = Interview::with(['candidate', 'interviewer'])->find($this->interviewId);

        if ($interview === null) {
            Log::warning('SendInterviewReminder: interview not found, skipping', [
                'interview_id' => $this->interviewId,
                'offset_minutes' => $this->offsetMinutes,
            ]);

            return;
        }

        app(InterviewReminderService::class)->sendReminder($interview, $this->offsetMinutes);
    }
}
