<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Models\Candidate;
use App\Models\Interview;
use App\Models\InterviewParticipant;
use App\Models\InterviewerAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class InterviewModelTest extends TestCase
{
    use RefreshDatabase;

    private function makeCandidate(array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-' . Str::uuid()->toString(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'email' => 'candidate@example.com',
            'phone' => '0000000000',
            'location' => 'Tehran',
            'status' => 'applied',
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 5,
            'employment_type' => 'full_time',
            'education_level' => 'bachelor',
        ], $overrides));
    }

    public function test_interview_creation_with_uuid(): void
    {
        $candidate = $this->makeCandidate();
        $interviewer = User::factory()->create();

        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $candidate->id,
            'interviewer_id' => $interviewer->id,
            'title' => 'Technical Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(2),
            'duration_minutes' => 30,
        ]);

        $this->assertNotNull($interview->id);
        $this->assertSame($candidate->id, $interview->candidate_id);
        $this->assertSame($interviewer->id, $interview->interviewer_id);
        $this->assertSame('scheduled', $interview->status);
        $this->assertTrue($interview->isUpcoming());
    }

    public function test_interview_auto_generates_uuid_when_not_provided(): void
    {
        $candidate = $this->makeCandidate();

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'title' => 'Auto UUID Test',
            'type' => 'phone',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(1),
        ]);

        $this->assertNotNull($interview->id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $interview->id);
    }

    public function test_interview_relations(): void
    {
        $candidate = $this->makeCandidate();
        $interviewer = User::factory()->create();

        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $candidate->id,
            'interviewer_id' => $interviewer->id,
            'title' => 'Test Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(1),
        ]);

        $this->assertSame($candidate->id, $interview->candidate->id);
        $this->assertSame($interviewer->id, $interview->interviewer->id);
    }

    public function test_interview_participant_creation_with_uuid(): void
    {
        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->makeCandidate()->id,
            'title' => 'Test Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(1),
        ]);
        $user = User::factory()->create();

        $participant = InterviewParticipant::create([
            'id' => (string) Str::uuid(),
            'interview_id' => $interview->id,
            'user_id' => $user->id,
            'role' => 'observer',
            'confirmed' => true,
        ]);

        $this->assertNotNull($participant->id);
        $this->assertSame($interview->id, $participant->interview_id);
        $this->assertSame($user->id, $participant->user_id);
        $this->assertSame('observer', $participant->role);
        $this->assertTrue($participant->confirmed);
    }

    public function test_interview_has_conflict_detection(): void
    {
        $interviewer = User::factory()->create();
        $start1 = now()->addDays(2)->setHour(10)->setMinute(0)->setSecond(0);

        $existing = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->makeCandidate()->id,
            'interviewer_id' => $interviewer->id,
            'title' => 'Existing Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => $start1,
            'duration_minutes' => 30,
        ]);

        // Overlapping slot
        $conflict = Interview::where('interviewer_id', $interviewer->id)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->contains(function ($i) use ($start1): bool {
                $newStart = $start1->copy()->addMinutes(15);
                $newEnd = $newStart->copy()->addMinutes(30);
                $existingStart = $i->scheduled_at;
                $existingEnd = $i->ends_at ?? $existingStart->copy()->addMinutes($i->duration_minutes);
                return $newStart->lt($existingEnd) && $newEnd->gt($existingStart);
            });

        $this->assertTrue($conflict);

        // Non-overlapping slot (2 hours later)
        $noConflict = Interview::where('interviewer_id', $interviewer->id)
            ->where('status', '!=', 'cancelled')
            ->get()
            ->contains(function ($i) use ($start1): bool {
                $newStart = $start1->copy()->addHours(2);
                $newEnd = $newStart->copy()->addMinutes(30);
                $existingStart = $i->scheduled_at;
                $existingEnd = $i->ends_at ?? $existingStart->copy()->addMinutes($i->duration_minutes);
                return $newStart->lt($existingEnd) && $newEnd->gt($existingStart);
            });

        $this->assertFalse($noConflict);
    }

    public function test_interviewer_availability_creation(): void
    {
        $user = User::factory()->create();

        $availability = InterviewerAvailability::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'date' => now()->addDays(3)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_available' => true,
        ]);

        $this->assertNotNull($availability->id);
        $this->assertSame($user->id, $availability->user_id);
        $this->assertTrue($availability->is_available);
        $this->assertInstanceOf(User::class, $availability->user);
    }

    public function test_interview_cascade_on_candidate_delete(): void
    {
        $candidate = $this->makeCandidate();
        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $candidate->id,
            'title' => 'Test Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(1),
        ]);

        $this->assertDatabaseHas('interviews', ['id' => $interview->id]);

        $candidate->delete();

        $this->assertDatabaseMissing('interviews', ['id' => $interview->id]);
    }

    public function test_interview_status_transitions(): void
    {
        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->makeCandidate()->id,
            'title' => 'Test Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDays(1),
        ]);

        $this->assertSame('scheduled', $interview->status);
        $this->assertTrue($interview->isUpcoming());

        $interview->update(['status' => 'completed']);
        $this->assertSame('completed', $interview->status);
        $this->assertFalse($interview->isUpcoming());

        $interview->update(['status' => 'cancelled']);
        $this->assertSame('cancelled', $interview->status);
    }

    public function test_interview_scheduler_available_slots(): void
    {
        $scheduler = app(\App\Services\Talent\Scheduling\InterviewScheduler::class);
        $interviewer = User::factory()->create();
        $date = now()->addDays(5)->toDateString();

        $slots = $scheduler->availableSlots((string) $interviewer->id, $date);

        $this->assertNotEmpty($slots);
        $this->assertArrayHasKey('start', $slots[0]);
        $this->assertArrayHasKey('end', $slots[0]);
        $this->assertArrayHasKey('available', $slots[0]);
        $this->assertTrue($slots[0]['available']);
    }

    public function test_interviewer_availability_windows(): void
    {
        $user = User::factory()->create();
        $fromDate = now()->toDateString();
        $toDate = now()->addDays(7)->toDateString();

        InterviewerAvailability::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'date' => now()->addDays(2)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'is_available' => true,
        ]);

        $availability = InterviewerAvailability::where('user_id', $user->id)
            ->whereBetween('date', [$fromDate, $toDate])
            ->where('is_available', true)
            ->get();

        $this->assertCount(1, $availability);
    }
}
