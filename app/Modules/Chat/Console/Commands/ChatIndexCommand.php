<?php

declare(strict_types=1);

namespace App\Modules\Chat\Console\Commands;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Services\CollectionIndexer;
use Illuminate\Console\Command;

class ChatIndexCommand extends Command
{
    protected $signature = 'chat:index
        {collection? : Index only this collection (default: all enabled collections)}
        {--list : List the registered collections and exit}';

    protected $description = 'Build the searchable chunk corpus (and vector embeddings) for the chat collections.';

    public function handle(CollectionRegistryInterface $registry, CollectionIndexer $indexer): int
    {
        if ($this->option('list')) {
            foreach ($registry->all() as $name => $config) {
                $this->line(sprintf(
                    '  %-24s %-6s %s',
                    $name,
                    (string) ($config['source_type'] ?? 'table'),
                    (string) ($config['description'] ?? '')
                ));
            }

            return self::SUCCESS;
        }

        $collection = $this->argument('collection');

        if ($collection !== null) {
            if (! $registry->has($collection)) {
                $this->error("Unknown collection: $collection");

                return self::FAILURE;
            }

            $count = $indexer->index($collection);
            $this->info("Indexed [{$collection}]: {$count} chunks.");

            return self::SUCCESS;
        }

        foreach ($indexer->indexAll() as $name => $count) {
            $this->info("Indexed [{$name}]: {$count} chunks.");
        }

        return self::SUCCESS;
    }
}
