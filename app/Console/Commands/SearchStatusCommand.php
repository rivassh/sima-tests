<?php

namespace App\Console\Commands;

use App\Services\Search\CandidateIndexer;
use App\Services\Search\Services\SearchService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Report Elasticsearch search health and index state.
 *
 * Usage: php artisan search:status
 */
class SearchStatusCommand extends Command
{
    protected $signature = 'search:status';

    protected $description = 'Show Elasticsearch health and candidates index status';

    public function handle(CandidateIndexer $indexer, SearchService $search): int
    {
        $index = $indexer->indexName();

        $this->line('Index:  ' . $index);
        $this->line('Hosts:  ' . implode(', ', (array) config('elasticsearch.hosts')));

        try {
            $health = $search->health();
            $exists = $indexer->ensureIndex(false);
            $count = $exists ? $search->countCandidates() : 0;

            $this->table(
                ['cluster status', 'nodes', 'shards', 'index exists', 'indexed docs'],
                [[
                    $health['status'] ?? 'unknown',
                    $health['number_of_nodes'] ?? 0,
                    $health['active_shards'] ?? 0,
                    $exists ? 'yes' : 'no',
                    $count,
                ]]
            );

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Elasticsearch unavailable: ' . $e->getMessage());
            $this->line('The kanban search endpoint will fall back to SQL.');

            return Command::FAILURE;
        }
    }
}