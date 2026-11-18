<?php

namespace App\Console\Commands;

use App\Services\Search\CandidateIndexer;
use Illuminate\Console\Command;
use Throwable;

/**
 * Create the `sima_candidates` index and (re)sync rows from the database.
 *
 * Usage:
 *   php artisan search:index                  # create if missing, then bulk-index
 *   php artisan search:index --fresh          # drop + recreate, then bulk-index
 *   php artisan search:index --chunk=1000     # tune bulk size
 */
class SearchIndexCommand extends Command
{
    protected $signature = 'search:index
        {--fresh : Drop and recreate the index before indexing}
        {--chunk=500 : Number of rows per bulk request}
        {--create-only : Only create the index, do not index rows}';

    protected $description = 'Create the Elasticsearch candidates index and sync candidates into it';

    public function handle(CandidateIndexer $indexer): int
    {
        $fresh = (bool) $this->option('fresh');
        $chunk = max(1, (int) $this->option('chunk'));

        try {
            $exists = $indexer->ensureIndex($fresh);
        } catch (Throwable $e) {
            $this->error('Elasticsearch unavailable: ' . $e->getMessage());

            return Command::FAILURE;
        }

        if (!$exists) {
            $this->error('Failed to create index ' . $indexer->indexName());

            return Command::FAILURE;
        }

        $this->info(($fresh ? 'Recreated' : 'Ready') . ' index: ' . $indexer->indexName());

        if ($this->option('create-only')) {
            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar(0);
        $bar->start();

        $result = $indexer->indexAll($chunk, function (int $done) use ($bar): void {
            $bar->setMaxSteps(max($bar->getMaxSteps(), $done));
            $bar->setProgress($done);
        });

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['indexed', 'failed', 'total', 'took (ms)'],
            [[$result['indexed'], $result['failed'], $result['total'], $result['took']]]
        );

        return $result['failed'] === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}