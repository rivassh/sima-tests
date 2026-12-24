<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Models\Candidate;
use App\Models\Interview;
use App\Models\User;
use App\Services\Talent\Scheduling\InterviewScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * task-wbs-029: scheduler-level slots + booking behaviour.
 */
class InterviewSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private InterviewScheduler $scheduler;

    private User $interviewer;

    private Candidate $candidate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scheduler = app(InterviewScheduler::class);
        $this->interviewer = User::factory()->create();
        $this->candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-' . Str::uuid()->toString(),
            'source' => 'test',
            'full_name' => 'Slots Candidate',
            'email' => 'slots@example.com',
            'phone' => '0000000000',
            'location' => 'Tehran',
            'status' => 'applied',
            'skills' => ['PHP'],
            'experience_years' => 1,
            'employment_type' => 'full_time',
            'education_level' => 'bachelor',
        ]);
    }

    private function bookAt(string $iso, int $duration = 30, string $status = 'scheduled'): Interview
    {
        return Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->candidate->id,
            'interviewer_id' => $this->interviewer->id,
            'title' => 'Booked',
            'type' => 'video',
            'status' => $status,
            'scheduled_at' => Carbon::parse($iso),
            'duration_minutes' => $duration,
        ]);
    }

    public function test_available_slots_grid_for_future_date(): void
    {
        $date = now()->addDays(5)->toDateString();

        $slots = $this->scheduler->availableSlots((string) $this->interviewer->id, $date);

        $this->assertCount(16, $slots);
        $this->assertStringStartsWith($date . 'T09:00:00', $slots[0]['start']);
        $this->assertStringEndsWith('T09:30:00' . substr($slots[0]['end'], 19), $slots[0]['end']);
        $this->assertStringStartsWith($date . 'T16:30:00', $slots[15]['start']);
        foreach ($slots as $slot) {
            $this->assertTrue($slot['available']);
        }
    }

    public function test_available_slots_past_date_is_empty(): void
    {
        $slots = $this->scheduler->availableSlots(
            (string) $this->interviewer->id,
            now()->subDay()->toDateString(),
        );

        $this->assertSame([], $slots);
    }

    public function test_available_slots_marks_conflicting_and_adjacent(): void
    {
        $date = now()->addDays(5)->toDateString();
        $this->bookAt($date . 'T10:00:00');

        $slots = collect($this->scheduler->availableSlots((string) $this->interviewer->id, $date))
            ->keyBy(fn ($s) => substr($s['start'], 11, 5));

        $this->assertFalse($slots['10:00']['available']);
        $this->assertTrue($slots['10:30']['available']);
        $this->assertTrue($slots['09:30']['available']);
    }

    public function test_available_slots_cancelled_booking_frees_slot(): void
    {
        $date = now()->addDays(5)->toDateString();
        $this->bookAt($date . 'T10:00:00', 30, 'cancelled');

        $slots = collect($this->scheduler->availableSlots((string) $this->interviewer->id, $date))
            ->keyBy(fn ($s) => substr($s['start'], 11, 5));

        $this->assertTrue($slots['10:00']['available']);
    }

    public function test_available_slots_duration_window_checks_proposed_length(): void
    {
        $date = now()->addDays(5)->toDateString();
        $this->bookAt($date . 'T10:30:00');

        // 60-minute proposals: 09:30-10:30 ends exactly at the booking (half-open, free),
        // 10:00-11:00 overlaps it (busy).
        $slots = collect($this->scheduler->availableSlots((string) $this->interviewer->id, $date, 60))
            ->keyBy(fn ($s) => substr($s['start'], 11, 5));

        $this->assertTrue($slots['09:30']['available']);
        $this->assertFalse($slots['10:00']['available']);
        $this->assertStringStartsWith($date . 'T10:30:00', $slots['09:30']['end']);
    }

    public function test_book_slot_creates_scheduled_interview(): void
    {
        $at = now()->addDays(3)->setHour(10)->toIso8601String();

        $interview = $this->scheduler->bookSlot([
            'candidate_id' => $this->candidate->id,
            'interviewer_id' => $this->interviewer->id,
            'title' => 'Booked Via Scheduler',
            'type' => 'video',
            'scheduled_at' => $at,
            'duration_minutes' => 45,
        ]);

        $this->assertInstanceOf(Interview::class, $interview);
        $this->assertSame('scheduled', $interview->status);
        $this->assertSame(45, (int) $interview->duration_minutes);
        $this->assertDatabaseHas('interviews', [
            'id' => $interview->id,
            'candidate_id' => $this->candidate->id,
            'status' => 'scheduled',
        ]);
    }

    public function test_book_slot_returns_null_on_conflict(): void
    {
        $at = now()->addDays(3)->setHour(10)->toIso8601String();
        $this->bookAt($at);

        $result = $this->scheduler->bookSlot([
            'candidate_id' => $this->candidate->id,
            'interviewer_id' => $this->interviewer->id,
            'title' => 'Double Booking',
            'type' => 'video',
            'scheduled_at' => $at,
            'duration_minutes' => 30,
        ]);

        $this->assertNull($result);
        $this->assertSame(1, Interview::count());
    }

    public function test_book_slot_ignores_cancelled_interviews(): void
    {
        $at = now()->addDays(3)->setHour(10)->toIso8601String();
        $this->bookAt($at, 30, 'cancelled');

        $interview = $this->scheduler->bookSlot([
            'candidate_id' => $this->candidate->id,
            'interviewer_id' => $this->interviewer->id,
            'title' => 'Rebooked After Cancel',
            'type' => 'video',
            'scheduled_at' => $at,
            'duration_minutes' => 30,
        ]);

        $this->assertInstanceOf(Interview::class, $interview);
    }

    public function test_book_slot_without_interviewer_skips_conflict_check(): void
    {
        $at = now()->addDays(3)->setHour(10)->toIso8601String();
        $this->bookAt($at);

        $interview = $this->scheduler->bookSlot([
            'candidate_id' => $this->candidate->id,
            'interviewer_id' => null,
            'title' => 'No Interviewer Needed',
            'type' => 'phone',
            'scheduled_at' => $at,
        ]);

        $this->assertInstanceOf(Interview::class, $interview);
        $this->assertSame(InterviewScheduler::SLOT_DURATION_MINUTES, (int) $interview->duration_minutes);
    }
}
