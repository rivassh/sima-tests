<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\User;
use App\Services\Search\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * Feature coverage for the kanban Elasticsearch search endpoint:
 * GET /api/v1/hr/candidates/search
 *
 * The endpoint delegates to SearchService when Elasticsearch is reachable and
 * degrades to a SQL LIKE search otherwise. Both paths are exercised here by
 * mocking the service (ES path) or forcing it to throw (SQL fallback path).
 */
class CandidateKanbanSearchTest extends TestCase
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

    public function test_search_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/hr/candidates/search?q=test');

        $response->assertStatus(401);
    }

    public function test_session_authenticated_browser_call_passes_api_auth_middleware(): void
    {
        // Regression: the SPA calls /api/v1/hr/* with the web session cookie.
        // The `api` middleware group must start the session so
        // ApiAuthMiddleware's `$request->user('web')` check resolves the user
        // (otherwise every browser call 401s). `withSession` simulates the
        // decrypted session cookie the browser would send.
        $user = User::factory()->create();
        $sessionKey = app('auth')->guard('web')->getName();

        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andReturn([
                    'results' => [],
                    'total' => 0,
                    'took' => 0,
                ]);
        });

        $response = $this->withSession([$sessionKey => $user->id])
            ->getJson('/api/v1/hr/candidates/search?q=test');

        $response->assertStatus(200);
    }

    public function test_search_returns_results_total_and_took_shape(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andReturn([
                    'results' => [[
                        'id' => 'abc',
                        'full_name' => 'Jane Doe',
                        'status' => 'shortlisted',
                    ]],
                    'total' => 42,
                    'took' => 7,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?q=jane');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'results',
            'total',
            'took',
            'source',
            'degraded',
        ]);
        $response->assertJson([
            'total' => 42,
            'took' => 7,
            'source' => 'elasticsearch',
            'degraded' => false,
        ]);
        $response->assertJsonPath('results.0.status', 'shortlisted');
    }

    public function test_es_decorate_results_derives_board_status_when_missing(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andReturn([
                    'results' => [
                        ['id' => 'abc', 'full_name' => 'No Board Status', 'status' => 'shortlisted'],
                        ['id' => 'def', 'full_name' => 'With Board Status', 'board_status' => 'پذیرفته شده'],
                    ],
                    'total' => 2,
                    'took' => 1,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?q=test');

        $response->assertStatus(200);
        $response->assertJsonPath('results.0.board_status', 'shortlisted');
        $response->assertJsonPath('results.0.board_status_label', 'شورت‌لیست');
        $response->assertJsonPath('results.1.board_status', 'پذیرفته شده');
    }

    public function test_search_results_default_status_to_applied_when_missing(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andReturn([
                    'results' => [['id' => 'abc', 'full_name' => 'No Status']],
                    'total' => 1,
                    'took' => 1,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search');

        $response->assertStatus(200);
        $response->assertJsonPath('results.0.status', 'applied');
    }

    public function test_search_passes_limit_and_offset_to_the_service(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->with(Mockery::on(function (array $params): bool {
                    return $params['limit'] === 2
                        && $params['offset'] === 4
                        && $params['skills'] === ['rust'];
                }))
                ->andReturn([
                    'results' => [],
                    'total' => 0,
                    'took' => 0,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?skills=rust&limit=2&offset=4');

        $response->assertStatus(200);
    }

    public function test_search_limit_is_capped_at_one_hundred(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->with(Mockery::on(function (array $params): bool {
                    return $params['limit'] === 100;
                }))
                ->andReturn([
                    'results' => [],
                    'total' => 0,
                    'took' => 0,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?limit=500');

        $response->assertStatus(200);
    }

    public function test_search_degrades_to_sql_when_elasticsearch_is_unavailable(): void
    {
        $this->makeCandidate(['full_name' => 'Ali Reza', 'email' => 'ali@example.com']);
        $this->makeCandidate(['full_name' => 'Sara Khan', 'email' => 'sara@example.com']);

        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andThrow(new \RuntimeException('Elasticsearch unavailable'));
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?q=Ali');

        $response->assertStatus(200);
        $response->assertJson([
            'source' => 'database',
            'degraded' => true,
            'total' => 1,
        ]);
        $response->assertJsonPath('results.0.full_name', 'Ali Reza');
        $response->assertJsonPath('results.0.status', 'applied');
    }

    public function test_sql_fallback_paginates_with_offset_and_limit(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->makeCandidate([
                'full_name' => "Person {$i}",
                'email' => "person{$i}@example.com",
            ]);
        }

        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->andThrow(new \RuntimeException('Elasticsearch unavailable'));
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?limit=2&offset=2');

        $response->assertStatus(200);
        $response->assertJson([
            'total' => 5,
            'degraded' => true,
        ]);
        $this->assertCount(2, $response->json('results'));
    }

    public function test_search_with_no_results_returns_total_zero_and_empty_results(): void
    {
        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->once()
                ->andReturn([
                    'results' => [],
                    'total' => 0,
                    'took' => 0,
                ]);
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?q=nonexistent');

        $response->assertStatus(200);
        $response->assertJson([
            'total' => 0,
            'degraded' => false,
        ]);
        $this->assertSame([], $response->json('results'));
    }

    public function test_sql_candidates_endpoint_still_returns_paginated_total(): void
    {
        $this->makeCandidate(['status' => 'applied']);
        $this->makeCandidate(['status' => 'rejected']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates?include_rejected=1&per_page=100');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data',
            'meta' => ['current_page', 'last_page', 'total', 'per_page'],
        ]);
        $response->assertJsonPath('meta.total', 2);
    }

    public function test_sql_fallback_includes_derived_board_status_when_missing(): void
    {
        $this->makeCandidate([
            'full_name' => 'Board Status One',
            'status' => 'applied',
            'board_status' => 'در حال بررسی',
        ]);
        $this->makeCandidate([
            'full_name' => 'Board Status Two',
            'status' => 'shortlisted',
            'board_status' => null,
        ]);

        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->andThrow(new \RuntimeException('Elasticsearch unavailable'));
        });

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/search?limit=100');

        $response->assertStatus(200);
        $rows = collect($response->json('results'));

        $one = $rows->firstWhere('full_name', 'Board Status One');
        $this->assertNotNull($one);
        $this->assertSame('در حال بررسی', $one['board_status']);

        $two = $rows->firstWhere('full_name', 'Board Status Two');
        $this->assertNotNull($two);
        $this->assertSame('shortlisted', $two['board_status']);
        $this->assertNotEmpty($two['board_status_label']);
    }
}