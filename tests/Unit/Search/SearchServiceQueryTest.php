<?php

namespace Tests\Unit\Search;

use App\Services\Search\Adapters\NoOpElasticsearchAdapter;
use App\Services\Search\CandidateIndexer;
use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Schema\IndexSchemaFactory;
use App\Services\Search\Services\SearchService;
use Mockery;
use Tests\TestCase;

/**
 * Unit coverage for the Elasticsearch query building and index naming.
 *
 * These tests pin the contract between {@see SearchService} and the client:
 * the fully-qualified index name (`sima_candidates`), the free-text clause
 * shape, and the archived-candidate exclusion. They run without a cluster.
 */
class SearchServiceQueryTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $searches = [];

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_index_name_uses_configured_prefix(): void
    {
        $indexer = new CandidateIndexer(
            new NoOpElasticsearchAdapter(['index_prefix' => 'sima_']),
            new IndexSchemaFactory()
        );

        $this->assertSame('sima_candidates', $indexer->indexName());
    }

    public function test_free_text_query_targets_candidate_name_fields(): void
    {
        $service = $this->service();

        $service->searchCandidates(['q' => 'رجب']);

        $query = $this->searches[0]['body']['query']['bool'];

        $multiMatch = $query['must'][0]['bool']['should'][0]['multi_match'];

        $this->assertSame('رجب', $multiMatch['query']);
        $this->assertStringContainsString('full_name', implode(',', $multiMatch['fields']));
        $this->assertStringContainsString('skills', implode(',', $multiMatch['fields']));
    }

    public function test_archived_candidates_are_excluded_by_default(): void
    {
        $service = $this->service();

        $service->searchCandidates(['q' => 'تهران']);

        $filters = json_encode($this->searches[0]['body']['query']['bool']['filter']);

        $this->assertStringContainsString('archived', (string) $filters);
    }

    public function test_explicit_statuses_replace_the_archived_exclusion(): void
    {
        $service = $this->service();

        $service->searchCandidates(['statuses' => ['shortlisted']]);

        $filters = $this->searches[0]['body']['query']['bool']['filter'];
        $last = end($filters);

        $this->assertSame(['terms' => ['status' => ['shortlisted']]], $last);
    }

    public function test_filter_only_queries_sort_by_indexed_at_instead_of_score(): void
    {
        $service = $this->service();

        $service->searchCandidates(['location' => 'تهران']);

        $body = $this->searches[0]['body'];

        $this->assertSame(['indexed_at' => ['order' => 'desc']], $body['sort']);
        $this->assertTrue($body['track_total_hits']);
    }

    public function test_text_queries_sort_by_relevance(): void
    {
        $service = $this->service();

        $service->searchCandidates(['q' => 'Python']);

        $this->assertSame(['_score' => ['order' => 'desc']], $this->searches[0]['body']['sort']);
    }

    public function test_pagination_is_forwarded(): void
    {
        $service = $this->service();

        $service->searchCandidates(['q' => 'Python', 'limit' => 7, 'offset' => 14]);

        $body = $this->searches[0]['body'];

        $this->assertSame(7, $body['size']);
        $this->assertSame(14, $body['from']);
    }

    public function test_skills_and_salary_filters_are_translated_to_es_clauses(): void
    {
        $service = $this->service();

        $service->searchCandidates([
            'skills' => ['Laravel'],
            'salary_min' => 1000,
            'salary_max' => 2000,
            'experience_min' => 3,
        ]);

        $query = json_encode($this->searches[0]['body']['query']);

        $this->assertStringContainsString('expected_salary', (string) $query);
        $this->assertStringContainsString('experience_years', (string) $query);
        $this->assertStringContainsString('Laravel', (string) $query);
    }

    /**
     * Build a SearchService wired to a client mock that records search bodies.
     */
    private function service(): SearchService
    {
        $client = Mockery::mock(ElasticsearchClientInterface::class);
        $client->shouldReceive('resolveIndex')->with('candidates')->andReturn('sima_candidates');
        $client->shouldReceive('search')->once()->andReturnUsing(function (string $index, array $body): array {
            $this->searches[] = compact('index', 'body');

            return ['took' => 1, 'hits' => ['total' => ['value' => 0], 'hits' => []]];
        });

        return new SearchService($client, new IndexSchemaFactory());
    }
}