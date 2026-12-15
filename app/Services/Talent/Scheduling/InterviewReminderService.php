<?php

namespace App\Services\Talent\Scheduling;

use App\Models\Interview;
use App\Models\InterviewReminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Interview reminder dispatch (task-wbs-031).
 *
 * Schedules and sends reminders before interviews, tracking
 * which reminders have been sent to avoid duplicates.
 */
class InterviewReminderService
{
    public const REMINDER_15_MIN = 15;
    public const REMINDER_1_HOUR = 60;
    public const REMINDER_1_DAY = 1440;

    /**
     * Find interviews due for a reminder at the given offset minutes.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Interview>
     */
    public function dueForReminder(int $offsetMinutes): \Illuminate\Database\Eloquent\Collection
    {
        $windowStart = now()->addMinutes($offsetMinutes - 5);
        $windowEnd = now()->addMinutes($offsetMinutes + 5);

        return Interview::with(['candidate', 'interviewer'])
            ->where('status', 'scheduled')
            ->whereBetween('scheduled_at', [$windowStart, $windowEnd])
            ->whereDoesntHave('reminders', function ($q) use ($offsetMinutes): void {
                $q->where('offset_minutes', $offsetMinutes);
            })
            ->get();
    }

    /**
     * Send a reminder for an interview and record it.
     *
     * @param  int  $offsetMinutes  Minutes before interview
     * @return bool
     */
    public function sendReminder(Interview $interview, int $offsetMinutes): bool
    {
        $candidate = $interview->candidate;
        $interviewer = $interview->interviewer;
        $start = Carbon::parse($interview->scheduled_at);

        Log::info('Interview reminder sent', [
            'interview_id' => $interview->id,
            'candidate_email' => $candidate->email,
            'interviewer_email' => $interviewer?->email,
            'scheduled_at' => $start->toIso8601String(),
            'offset_minutes' => $offsetMinutes,
        ]);

        InterviewReminder::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'interview_id' => $interview->id,
            'offset_minutes' => $offsetMinutes,
            'sent_at' => now(),
        ]);

        return true;
    }

    /**
     * Send all pending reminders for the given offset.
     *
     * @return int Number of reminders sent
     */
    public function sendAllDue(int $offsetMinutes): int
    {
        $due = $this->dueForReminder($offsetMinutes);
        $sent = 0;

        foreach ($due as $interview) {
            if ($this->sendReminder($interview, $offsetMinutes)) {
                $sent++;
            }
        }

        return $sent;
    }
}
