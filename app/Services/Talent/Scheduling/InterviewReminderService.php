<?php

declare(strict_types=1);

namespace App\Services\Talent\Scheduling;

use App\Jobs\SendInterviewReminder;
use App\Models\Interview;
use App\Models\InterviewReminder;
use App\Models\User;
use App\Notifications\HR\InterviewReminderNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Interview reminder dispatch (task-wbs-031).
 *
 * Reminders are driven by configurable offsets (default 24h / 1h / 15m
 * before the interview, see config/hr.php). The scheduler command scans
 * for due reminders and pushes one queued SendInterviewReminder job per
 * (interview, offset) pair — the pipeline queue — so delivery failures
 * retry per-reminder instead of blocking a batch.
 *
 * Idempotency: a row in interview_reminders for (interview, offset) is
 * written only after successful delivery; due scans exclude interviews
 * that already have that row, and sendReminder() re-checks before sending.
 */
class InterviewReminderService
{
    public const REMINDER_15_MIN = 15;

    public const REMINDER_1_HOUR = 60;

    public const REMINDER_1_DAY = 1440;

    public const DEFAULT_OFFSETS = [self::REMINDER_1_DAY, self::REMINDER_1_HOUR, self::REMINDER_15_MIN];

    /**
     * Configured reminder offsets in minutes, descending.
     * Accepts an array or a CSV string from the env, drops invalid
     * values, and falls back to the defaults when nothing valid remains.
     *
     * @return list<int>
     */
    public function offsets(): array
    {
        $raw = config('hr.interview_reminders.offsets_minutes', self::DEFAULT_OFFSETS);
        $values = is_string($raw) ? explode(',', $raw) : (array) $raw;

        $offsets = [];
        foreach ($values as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                $offsets[] = (int) $value;
            }
        }

        $offsets = array_values(array_unique($offsets));
        rsort($offsets);

        return $offsets !== [] ? $offsets : self::DEFAULT_OFFSETS;
    }

    public function enabled(): bool
    {
        return (bool) config('hr.interview_reminders.enabled', true);
    }

    /**
     * Find interviews due for a reminder at the given offset.
     *
     * Catch-up window (scheduled_at in (now, now+offset]) instead of an
     * exact ±tick window around now+offset: the scheduler runs every
     * 5 minutes and may be delayed, so a reminder whose exact tick was
     * missed is still sent on the next run as long as the interview has
     * not started. Interviews already reminded at this offset, past
     * interviews, and non-scheduled interviews are excluded.
     *
     * @return Collection<int, Interview>
     */
    public function dueForReminder(int $offsetMinutes): Collection
    {
        return Interview::with(['candidate', 'interviewer'])
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>', now())
            ->where('scheduled_at', '<=', now()->addMinutes($offsetMinutes))
            ->whereDoesntHave('reminders', function ($q) use ($offsetMinutes): void {
                $q->where('offset_minutes', $offsetMinutes);
            })
            ->orderBy('scheduled_at')
            ->get();
    }

    /**
     * Send a reminder for one interview at the given offset and record it.
     *
     * The interview_reminders row is created only after delivery succeeds,
     * so a delivery failure leaves no row and the queued job (or the next
     * scheduler tick) retries. Returns false — without sending — when the
     * reminder was already sent, the interview is no longer scheduled, it
     * has already started, or there is nobody to notify.
     *
     * @throws InvalidArgumentException for a non-positive offset
     * @throws \Throwable whatever delivery throws (for queue retry)
     */
    public function sendReminder(Interview $interview, int $offsetMinutes): bool
    {
        if ($offsetMinutes <= 0) {
            throw new InvalidArgumentException('Reminder offset must be a positive number of minutes.');
        }

        if ($interview->status !== 'scheduled' || $interview->scheduled_at === null || $interview->scheduled_at->isPast()) {
            return false;
        }

        if ($interview->reminders()->where('offset_minutes', $offsetMinutes)->exists()) {
            return false;
        }

        $recipients = collect();
        if ($interview->candidate !== null) {
            $recipients->push($interview->candidate);
        }
        if ($interview->interviewer instanceof User) {
            $recipients->push($interview->interviewer);
        }

        if ($recipients->isEmpty()) {
            Log::warning('Interview reminder skipped: no recipients', [
                'interview_id' => $interview->id,
                'offset_minutes' => $offsetMinutes,
            ]);

            return false;
        }

        $interview->loadMissing(['candidate', 'interviewer']);

        Notification::send($recipients, new InterviewReminderNotification($interview, $offsetMinutes));

        InterviewReminder::create([
            'id' => (string) Str::uuid(),
            'interview_id' => $interview->id,
            'offset_minutes' => $offsetMinutes,
            'sent_at' => now(),
        ]);

        Log::info('Interview reminder sent', [
            'interview_id' => $interview->id,
            'candidate_email' => $interview->candidate?->email,
            'interviewer_email' => $interview->interviewer?->email,
            'scheduled_at' => $interview->scheduled_at->toIso8601String(),
            'offset_minutes' => $offsetMinutes,
            'recipient_count' => $recipients->count(),
        ]);

        return true;
    }

    /**
     * Send all due reminders for one offset synchronously.
     * A failure for one interview is logged and does not stop the rest;
     * no row is written for the failed interview, so it stays due.
     *
     * @return int Number of reminders sent
     */
    public function sendAllDue(int $offsetMinutes): int
    {
        $sent = 0;

        foreach ($this->dueForReminder($offsetMinutes) as $interview) {
            try {
                if ($this->sendReminder($interview, $offsetMinutes)) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                Log::error('Interview reminder failed', [
                    'interview_id' => $interview->id,
                    'offset_minutes' => $offsetMinutes,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    /**
     * Queue one SendInterviewReminder job per due (interview, offset) pair.
     * With no offset given, all configured offsets are scanned.
     *
     * @return int Number of jobs dispatched
     */
    public function queueDueReminders(?int $offsetMinutes = null): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $offsets = $offsetMinutes !== null ? [$offsetMinutes] : $this->offsets();
        $dispatched = 0;

        foreach ($offsets as $offset) {
            foreach ($this->dueForReminder($offset) as $interview) {
                SendInterviewReminder::dispatch($interview->id, $offset);
                $dispatched++;
            }
        }

        return $dispatched;
    }
}
