<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Talent\Crawlers\LinkedIn\LinkedInCollectionService;
use Illuminate\Console\Command;

/**
 * Collects candidate profiles from LinkedIn SDUI into ســـیــمـا's `candidates` table.
 */
class LinkedInCollectCommand extends Command
{
    protected $signature = 'linkedin:collect
                            {--query= : Search query string}
                            {--max-pages=0 : Stop after N pages (0 = no limit)}';

    protected $description = 'Collect candidate profiles from LinkedIn SDUI into the database';

    public function handle(LinkedInCollectionService $collectionService): int
    {
        $query = $this->option('query');

        if (! $query) {
            $this->error('Required argument "--query" is missing.');
            return self::FAILURE;
        }

        $this->info("Collecting candidate profiles from LinkedIn SDUI for query: {$query}");

        $maxPages = (int) $this->option('max-pages', 0);
        $result = $collectionService->collect($query, $maxPages);

        if (! ($result['success'] ?? false)) {
            $this->error('LinkedIn collection failed: '.($result['error'] ?? 'unknown error'));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Collected %d candidates across %d page(s) (complete: %s).',
            $result['item_count'] ?? 0,
            $result['page_count'] ?? 0,
            ($result['is_complete'] ?? false) ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }
}