<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Talent\Crawlers\JobVisionTalentPoolCrawler;
use Illuminate\Console\Command;

/**
 * Crawl talent pool candidates from JobVision folder 126099.
 *
 * Usage:
 *   php artisan talent:crawl-pool --limit=100
 */
class CrawlTalentPoolCommand extends Command
{
    protected $signature = 'talent:crawl-pool
        {--limit=0 : Maximum number of candidates to crawl (0 = no limit)}
        {--batch=50 : Number of candidates to process per batch}
        {--dry-run : Run without persisting to database}';

    protected $description = 'Crawl all candidates from JobVision talent pool (folder 126099)';

    public function handle(JobVisionTalentPoolCrawler $crawler): int
    {
        $limit = (int) $this->option('limit');
        $batchSize = (int) $this->option('batch');
        $dryRun = (bool) $this->option('dry-run');

        if ($batchSize <= 0) {
            $batchSize = 50;
        }

        if ($dryRun) {
            $this->info('Running in dry-run mode - no data will be persisted');
        }

        $this->info('Starting talent pool crawl...');
        $this->info('Folder ID: 126099');
        if ($limit > 0) {
            $this->info("Limit: {$limit}");
        }
        $this->info("Batch size: {$batchSize}");

        try {
            $result = $crawler->crawlAll($limit > 0 ? $limit : null, $dryRun, $batchSize);

            if ($result['success']) {
                $this->info('Talent pool crawl completed successfully');
                $this->table(
                    ['Metric', 'Value'],
                    [
                        ['Total Processed', $result['total_processed']],
                        ['Stored', $result['total_stored']],
                        ['Failed', $result['total_failed']],
                    ]
                );

                return self::SUCCESS;
            }

            $this->error('Talent pool crawl failed: ' . ($result['error'] ?? 'Unknown error'));
            return self::FAILURE;

        } catch (\Exception $e) {
            $this->error('Talent pool crawl failed with exception: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}