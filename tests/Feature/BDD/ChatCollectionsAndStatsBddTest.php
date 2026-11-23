<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Collections and Stats
 *
 * As a QA engineer
 * I want to verify the collections and stats endpoints
 * So that clients can discover knowledge corpora and see deterministic counts.
 */
class ChatCollectionsAndStatsBddTest extends TestCase
{
    #[Test]
    public function list_collections_returns_available_corpora(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/chat/collections')->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function stats_returns_deterministic_counts(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/chat/stats')->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'candidates' => ['total', 'applied', 'shortlisted', 'hired'],
                    'job_posts' => ['total', 'active'],
                    'hr' => ['employees_total', 'employees_active', 'departments'],
                    'last_sync_at',
                ],
            ]);
    }

    #[Test]
    public function stats_candidates_total_matches_database(): void
    {
        Sanctum::actingAs(User::factory()->create());

        // Candidate model does not use HasFactory, create directly with IDs
        for ($i = 0; $i < 5; $i++) {
            \App\Models\Candidate::create([
                'id' => $i + 1,
                'external_id' => 'ext-' . ($i + 1),
                'source' => 'manual',
                'full_name' => 'Test Candidate ' . $i,
                'name' => 'Test Candidate ' . $i,
                'status' => 'applied',
            ]);
        }

        $response = $this->getJson('/api/v1/chat/stats')->assertStatus(200);

        $response->assertJsonPath('data.candidates.total', 5);
    }
}
