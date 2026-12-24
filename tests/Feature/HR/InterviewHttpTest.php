<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\Interview;
use App\Models\JobPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class InterviewHttpTest extends TestCase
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

    public function test_store_201_creates_interview(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();
        $interviewer = User::factory()->create();
        $jobPost = JobPost::create([
            'external_id' => 'ext-job-' . Str::uuid()->toString(),
            'source' => 'test',
            'title' => 'Laravel Role',
        ]);

        $response = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Technical Interview',
            'type' => 'video',
            'scheduled_at' => Carbon::parse('+3 days')->setHour(10)->setMinute(0)->toIso8601String(),
            'duration_minutes' => 30,
            'interviewer_id' => $interviewer->id,
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure(['message', 'data']);
        $this->assertSame('scheduled', $response->json('data.status'));
        $this->assertSame($candidate->id, $response->json('data.candidate_id'));
        $this->assertSame($interviewer->id, $response->json('data.interviewer_id'));
    }

    public function test_store_409_on_interviewer_conflict(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate1 = $this->makeCandidate(['full_name' => 'Candidate One']);
        $candidate2 = $this->makeCandidate(['full_name' => 'Candidate Two']);
        $interviewer = User::factory()->create();
        $scheduledAt = Carbon::parse('+3 days')->setHour(10)->setMinute(0)->toIso8601String();

        $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate1->id,
            'title' => 'First Interview',
            'type' => 'video',
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => 30,
            'interviewer_id' => $interviewer->id,
        ])->assertStatus(201);

        $response = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate2->id,
            'title' => 'Second Interview',
            'type' => 'video',
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => 30,
            'interviewer_id' => $interviewer->id,
        ]);

        $response->assertStatus(409);
        $response->assertJson(['message' => 'Interviewer has a conflicting interview at this time.']);
    }

    public function test_store_422_on_invalid_interviewer_id(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();

        $response = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate->id,
            'title' => 'Bad Interview',
            'type' => 'video',
            'scheduled_at' => Carbon::parse('+3 days')->toIso8601String(),
            'interviewer_id' => 'not-an-integer',
        ]);

        $response->assertStatus(422);
    }

    public function test_slots_returns_available_and_unavailable(): void
    {
        $this->actingAs(User::factory()->create());

        $interviewer = User::factory()->create();
        $date = Carbon::parse('+5 days')->toDateString();

        // Book one slot to make it unavailable
        $busySlot = Carbon::parse($date . ' 10:00:00');
        Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->makeCandidate()->id,
            'interviewer_id' => $interviewer->id,
            'title' => 'Busy Slot',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => $busySlot,
            'duration_minutes' => 30,
        ]);

        $response = $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id . '?date=' . $date);

        $response->assertStatus(200);
        $slots = $response->json('data.slots');
        $busyFound = collect($slots)->first(fn ($s) => str_starts_with($s['start'], $date . 'T10:00:00'));
        $this->assertNotNull($busyFound);
        $this->assertFalse($busyFound['available']);
    }

    public function test_slots_unknown_interviewer_returns_404(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/v1/hr/interviews/slots/999999?date=' . now()->addDays(5)->toDateString())
            ->assertStatus(404)
            ->assertJson(['message' => 'Interviewer not found.']);
    }

    public function test_slots_requires_valid_date(): void
    {
        $this->actingAs(User::factory()->create());
        $interviewer = User::factory()->create();

        $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id)
            ->assertStatus(422);

        $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id . '?date=2026-13-40')
            ->assertStatus(422);
    }

    public function test_slots_rejects_out_of_range_duration(): void
    {
        $this->actingAs(User::factory()->create());
        $interviewer = User::factory()->create();
        $date = now()->addDays(5)->toDateString();

        $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id . '?date=' . $date . '&duration_minutes=10')
            ->assertStatus(422);
    }

    public function test_slots_full_grid_with_duration(): void
    {
        $this->actingAs(User::factory()->create());
        $interviewer = User::factory()->create();
        $date = now()->addDays(5)->toDateString();

        $response = $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id . '?date=' . $date . '&duration_minutes=60');

        $response->assertStatus(200)
            ->assertJsonPath('data.date', $date)
            ->assertJsonPath('data.duration_minutes', 60);

        $slots = $response->json('data.slots');
        $this->assertCount(16, $slots);
        $this->assertStringStartsWith($date . 'T09:00:00', $slots[0]['start']);
        $this->assertStringStartsWith($date . 'T10:00:00', $slots[0]['end']);
        $this->assertTrue($slots[0]['available']);
    }

    public function test_slots_requires_authentication(): void
    {
        $interviewer = User::factory()->create();

        $this->getJson('/api/v1/hr/interviews/slots/' . $interviewer->id . '?date=' . now()->addDays(5)->toDateString())
            ->assertStatus(401);
    }

    public function test_store_404_on_unknown_candidate(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => Str::uuid(),
            'title' => 'Ghost Interview',
            'type' => 'video',
            'scheduled_at' => Carbon::parse('+3 days')->toIso8601String(),
        ]);

        $response->assertStatus(422);
    }

    public function test_index_returns_interviews(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();
        Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $candidate->id,
            'title' => 'List Test Interview',
            'type' => 'phone',
            'status' => 'scheduled',
            'scheduled_at' => Carbon::parse('+2 days'),
            'duration_minutes' => 30,
        ]);

        $response = $this->getJson('/api/v1/hr/interviews');

        $response->assertStatus(200);
        $response->assertJsonStructure(['data', 'meta']);
        $this->assertGreaterThanOrEqual(1, $response->json('data.0'));
    }

    public function test_store_without_interviewer_id_succeeds(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();

        $response = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate->id,
            'title' => 'Unassigned Interview',
            'type' => 'video',
            'scheduled_at' => Carbon::parse('+3 days')->setHour(12)->toIso8601String(),
            'duration_minutes' => 30,
        ]);

        $response->assertStatus(201);
        $this->assertNull($response->json('data.interviewer_id'));
        $this->assertDatabaseHas('interviews', [
            'candidate_id' => $candidate->id,
            'title' => 'Unassigned Interview',
            'interviewer_id' => null,
        ]);
    }

    public function test_update_without_interviewer_id_key_keeps_interviewer(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();
        $interviewer = User::factory()->create();

        $created = $this->postJson('/api/v1/hr/interviews', [
            'candidate_id' => $candidate->id,
            'title' => 'Original Title',
            'type' => 'video',
            'scheduled_at' => Carbon::parse('+4 days')->setHour(10)->toIso8601String(),
            'interviewer_id' => $interviewer->id,
        ])->assertStatus(201);

        $response = $this->putJson('/api/v1/hr/interviews/' . $created->json('data.id'), [
            'title' => 'Renamed Only',
        ]);

        $response->assertStatus(200);
        $this->assertSame('Renamed Only', $response->json('data.title'));
        $this->assertSame($interviewer->id, (int) $response->json('data.interviewer_id'));
    }

    public function test_ics_unknown_interview_returns_404(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/v1/hr/interviews/' . Str::uuid() . '/ics')
            ->assertStatus(404);
    }

    public function test_ics_returns_calendar_file(): void
    {
        $this->actingAs(User::factory()->create());

        $candidate = $this->makeCandidate();
        $interviewer = User::factory()->create(['email' => 'interviewer@example.com', 'name' => 'Interviewer']);

        $interview = Interview::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $candidate->id,
            'interviewer_id' => $interviewer->id,
            'title' => 'ICS Test Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => Carbon::parse('+3 days'),
            'duration_minutes' => 30,
        ]);

        $response = $this->getJson('/api/v1/hr/interviews/' . $interview->id . '/ics');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertStringContainsString('BEGIN:VCALENDAR', $response->getContent());
        $this->assertStringContainsString('ICS Test Interview', $response->getContent());
    }
}
