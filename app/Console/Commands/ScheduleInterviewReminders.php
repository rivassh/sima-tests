<?php

namespace App\Console\Commands;

use App\Jobs\InterviewReminderJob;
use App\Models\Interview;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ScheduleInterviewReminders extends Command
{
    protected $signature = 'interviews:schedule-reminders
        {--dry-run : Show which interviews would be scheduled without dispatching jobs}
        {--window=60 : Time window in minutes to look for upcoming interviews}';

    protected $description = 'Schedule interview reminders for upcoming interviews';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $window = (int) $this->option('window');

        $now = now();
        $windowEnd = $now->copy()->addMinutes($window);

        $interviews = Interview::query()
            ->where('status', Interview::STATUS_SCHEDULED)
            ->where('reminders_enabled', true)
            ->where('scheduled_at', '>', $now)
            ->where('scheduled_at', '<=', $windowEnd)
            ->get();

        if ($interviews->isEmpty()) {
            $this->info('No upcoming interviews found in the specified window.');

            return self::SUCCESS;
        }

        $this->info("Found {$interviews->count()} upcoming interview(s) in the next {$window} minutes.");

        $scheduled = 0;

        foreach ($interviews as $interview) {
            $schedule = $interview->getReminderSchedule();

            if (empty($schedule)) {
                $this->line("<comment>Skipping interview {$interview->id}: no reminder schedule configured</comment>");

                continue;
            }

            foreach ($schedule as $reminderTimeString => $type) {
                $reminderTime = Carbon::parse($reminderTimeString);

                if ($reminderTime->isPast()) {
                    if (! $dryRun && $interview->last_reminder_sent_at && $interview->last_reminder_sent_at->gte($reminderTime)) {
                        continue;
                    }
                }

                $delay = $now->diffInSeconds($reminderTime, false);

                if ($delay < 0) {
                    $delay = 0;
                }

                // Use the reminder type from the schedule
                $type = $type;

                if ($dryRun) {
                    $this->line("Would schedule: Interview {$interview->id} - {$type} at {$reminderTime->format('Y-m-d H:i')} (delay: {$delay}s)");

                    continue;
                }

                InterviewReminderJob::dispatch($interview->id, $type)
                    ->delay($delay)
                    ->onQueue('interviews');

                $this->line("Scheduled: Interview {$interview->id} - {$type} at {$reminderTime->format('Y-m-d H:i')}");
                $scheduled++;
            }
        }

        if (! $dryRun) {
            $this->info("Dispatched {$scheduled} reminder job(s) to the queue.");
        }

        return self::SUCCESS;
    }

    protected function getReminderType(Carbon $reminderTime, Carbon $scheduledAt): string
    {
        $diffMinutes = $reminderTime->diffInMinutes($scheduledAt, false);

        if ($diffMinutes <= 15) {
            return '15m';
        } elseif ($diffMinutes <= 60) {
            return '1h';
        } elseif ($diffMinutes <= 1440) {
            return '24h';
        }

        return 'default';
    }
}
