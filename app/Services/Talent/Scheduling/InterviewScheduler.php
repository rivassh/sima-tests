<?php

namespace App\Services\Talent\Scheduling;

use App\Models\Interview;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Interview scheduling with conflict detection (task-wbs-028 / task-wbs-029).
 *
 * Provides:
 *  - availableSlots(): free 30-min slots for an interviewer on a given date
 *  - bookSlot(): create an interview, rejecting on interviewer conflict
 *  - detectConflict(): check whether a proposed slot collides with existing interviews
 */
class InterviewScheduler
{
    public const SLOT_DURATION_MINUTES = 30;
    public const WORKDAY_START_HOUR = 9;
    public const WORKDAY_END_HOUR = 17;

    /**
     * Return available interview slots for an interviewer on a given date.
     * Slots are offered on a 30-minute grid (09:00-17:00); $durationMinutes
     * is the length of the proposed booking each slot is checked against.
     *
     * @param  string  $interviewerId  User ID
     * @param  string  $date           YYYY-MM-DD
     * @return array<int, array{start: string, end: string, available: bool}>
     */
    public function availableSlots(string $interviewerId, string $date, int $durationMinutes = self::SLOT_DURATION_MINUTES): array
    {
        $day = Carbon::parse($date);
        $slots = [];

        for ($hour = self::WORKDAY_START_HOUR; $hour < self::WORKDAY_END_HOUR; $hour++) {
            for ($minute = 0; $minute < 60; $minute += self::SLOT_DURATION_MINUTES) {
                $start = $day->copy()->setHour($hour)->setMinute($minute)->setSecond(0);
                $end = $start->copy()->addMinutes($durationMinutes);

                if ($start->isPast()) {
                    continue;
                }

                $conflict = $this->detectConflict($interviewerId, $start->toIso8601String(), $durationMinutes);

                $slots[] = [
                    'start' => $start->toIso8601String(),
                    'end' => $end->toIso8601String(),
                    'available' => ! $conflict,
                ];
            }
        }

        return $slots;
    }

    /**
     * Check whether a proposed slot conflicts with existing interviews.
     *
     * @param  string  $interviewerId  User UUID
     * @param  string  $scheduledAt    ISO-8601 start time
     * @param  int     $durationMinutes
     * @param  string|null  $excludeId  Interview UUID to exclude (reschedule)
     * @return bool
     */
    public function detectConflict(string $interviewerId, string $scheduledAt, int $durationMinutes, ?string $excludeId = null): bool
    {
        return Interview::where('interviewer_id', $interviewerId)
            ->where('status', '!=', 'cancelled')
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->get()
            ->contains(function (Interview $existing) use ($scheduledAt, $durationMinutes): bool {
                $newStart = Carbon::parse($scheduledAt);
                $newEnd = $newStart->copy()->addMinutes($durationMinutes);

                $existingStart = $existing->scheduled_at;
                $existingEnd = $existing->ends_at ?? $existingStart->copy()->addMinutes($existing->duration_minutes);

                return $newStart->lt($existingEnd) && $newEnd->gt($existingStart);
            });
    }

    /**
     * Book an interview slot. Returns the created Interview or null on conflict.
     */
    public function bookSlot(array $data): ?Interview
    {
        $interviewerId = $data['interviewer_id'] ?? null;
        $scheduledAt = $data['scheduled_at'];
        $durationMinutes = $data['duration_minutes'] ?? self::SLOT_DURATION_MINUTES;

        if ($interviewerId !== null && $this->detectConflict($interviewerId, $scheduledAt, $durationMinutes)) {
            return null;
        }

        $interview = Interview::create(array_merge($data, [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'status' => $data['status'] ?? 'scheduled',
            'duration_minutes' => $durationMinutes,
        ]));

        return $interview;
    }

    /**
     * Get interviewer availability windows for a date range.
     *
     * @param  string  $userId
     * @param  string  $fromDate  YYYY-MM-DD
     * @param  string  $toDate    YYYY-MM-DD
     * @return Collection
     */
    public function interviewerAvailability(string $userId, string $fromDate, string $toDate): Collection
    {
        return \App\Models\InterviewerAvailability::where('user_id', $userId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->where('is_available', true)
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();
    }
}
