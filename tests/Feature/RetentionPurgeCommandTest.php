<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Models\ChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RetentionPurgeCommandTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'retention.candidates.archived_days' => 365,
            'retention.candidates.raw_profile_days' => 180,
            'retention.screening_results.days' => 365,
            'retention.chat_history.days' => 180,
        ]);
    }

    public function test_dry_run_reports_expired_data_without_changing_anything(): void
    {
        $archived = $this->candidate(['status' => 'archived'], 400);
        $this->candidate(['status' => 'applied'], 400);
        $chat = $this->conversation(400);
        $screening = $this->screeningResult(400);

        $this->artisan('candidates:purge-expired')
            ->expectsOutputToContain('Expired archived/rejected candidates: 1')
            ->expectsOutputToContain('Stale raw profiles: 1')
            ->expectsOutputToContain('Expired screening results: 1')
            ->expectsOutputToContain('Expired chat conversations: 1')
            ->assertExitCode(0);

        $this->assertDatabaseHas('candidates', ['id' => $archived['id']]);
        $this->assertDatabaseHas('chat_conversations', ['id' => $chat['id']]);
        $this->assertDatabaseHas('screening_results', ['id' => $screening]);
    }

    public function test_execute_deletes_archived_rows_and_strips_stale_raw_profiles(): void
    {
        $oldArchived = $this->candidate(['status' => 'archived'], 400);
        $newArchived = $this->candidate(['status' => 'archived'], 30);
        $oldApplied = $this->candidate(['status' => 'applied'], 400);
        $freshApplied = $this->candidate(['status' => 'applied'], 30);

        $this->artisan('candidates:purge-expired', ['--execute' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('candidates', ['id' => $oldArchived['id']]);
        $this->assertDatabaseHas('candidates', ['id' => $newArchived['id']]);
        $this->assertDatabaseHas('candidates', ['id' => $oldApplied['id'], 'raw_profile' => null]);
        $this->assertDatabaseHas('candidates', ['id' => $freshApplied['id']]);
        $this->assertSame(
            ['raw' => 'payload'],
            json_decode((string) DB::table('candidates')->where('id', $freshApplied['id'])->value('raw_profile'), true)
        );
    }

    public function test_execute_purges_expired_screening_results(): void
    {
        $old = $this->screeningResult(400);
        $recent = $this->screeningResult(30);

        $this->artisan('candidates:purge-expired', ['--execute' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('screening_results', ['id' => $old]);
        $this->assertDatabaseHas('screening_results', ['id' => $recent]);
    }

    public function test_execute_purges_expired_chat_conversations_with_their_messages(): void
    {
        $old = $this->conversation(400);
        $recent = $this->conversation(30);

        $this->artisan('candidates:purge-expired', ['--execute' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('chat_conversations', ['id' => $old['id']]);
        $this->assertDatabaseHas('chat_conversations', ['id' => $recent['id']]);
        $this->assertDatabaseMissing('chat_messages', ['conversation_id' => $old['id']]);
        $this->assertDatabaseHas('chat_messages', ['conversation_id' => $recent['id']]);
    }

    public function test_execute_with_missing_screening_config_skips_screenings_and_purges_the_rest(): void
    {
        config(['retention.screening_results.days' => null]);

        $archived = $this->candidate(['status' => 'archived'], 400);
        $chat = $this->conversation(400);
        $screening = $this->screeningResult(400);

        $this->artisan('candidates:purge-expired', ['--execute' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('candidates', ['id' => $archived['id']]);
        $this->assertDatabaseMissing('chat_conversations', ['id' => $chat['id']]);
        $this->assertDatabaseMissing('chat_messages', ['conversation_id' => $chat['id']]);
        $this->assertDatabaseHas('screening_results', ['id' => $screening]);
    }

    public function test_execute_with_non_numeric_chat_config_skips_chat_and_purges_the_rest(): void
    {
        config(['retention.chat_history.days' => 'abc']);

        $archived = $this->candidate(['status' => 'archived'], 400);
        $chat = $this->conversation(400);
        $screening = $this->screeningResult(400);

        $this->artisan('candidates:purge-expired', ['--execute' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('candidates', ['id' => $archived['id']]);
        $this->assertDatabaseMissing('screening_results', ['id' => $screening]);
        $this->assertDatabaseHas('chat_conversations', ['id' => $chat['id']]);
        $this->assertDatabaseHas('chat_messages', ['conversation_id' => $chat['id']]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{id: string}
     */
    private function candidate(array $overrides, int $ageDays): array
    {
        $id = (string) Str::uuid();
        $timestamp = now()->subDays($ageDays);

        DB::table('candidates')->insert(array_merge([
            'id' => $id,
            'external_id' => 'ext-'.$id,
            'source' => 'jobvision',
            'full_name' => 'Retention Test',
            'status' => 'applied',
            'raw_profile' => json_encode(['raw' => 'payload']),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $overrides));

        return ['id' => $id];
    }

    /**
     * @return array{id: int}
     */
    private function conversation(int $ageDays): array
    {
        $timestamp = now()->subDays($ageDays);

        $id = DB::table('chat_conversations')->insertGetId([
            'slug_id' => (string) Str::uuid(),
            'title' => 'Retention Test',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        ChatMessage::query()->create([
            'conversation_id' => $id,
            'uuid' => (string) Str::uuid(),
            'role' => 'user',
            'content' => 'hello',
        ]);

        return ['id' => $id];
    }

    private function screeningResult(int $ageDays): string
    {
        $id = (string) Str::uuid();
        $timestamp = now()->subDays($ageDays);

        DB::table('screening_results')->insert([
            'id' => $id,
            'source' => 'jobvision',
            'external_id' => 'ext-'.$id,
            'result_data' => json_encode(['score' => 1]),
            'status' => 'completed',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $id;
    }
}
