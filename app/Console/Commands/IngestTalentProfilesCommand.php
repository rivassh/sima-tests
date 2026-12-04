<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Talent\Pipeline\ProfileIngestionPipeline;
use App\Services\Talent\RateLimiting\IngestionRateLimiter;
use Illuminate\Console\Command;

/**
 * Ingest external talent profiles through the rate-limited ingestion pipeline.
 *
 * Usage:
 *   php artisan talent:ingest jobvision --batch=/path/to/payloads.json --limit=100
 */
class IngestTalentProfilesCommand extends Command
{
    protected $signature = 'talent:ingest
        {source : Source identifier (e.g. jobvision, linkedin)}
        {--batch= : Path to a JSON file containing an array of raw payloads}
        {--limit=0 : Maximum number of payloads to ingest (0 = no limit)}';

    protected $description = 'Ingest external talent profiles through the rate-limited pipeline';

    public function handle(ProfileIngestionPipeline $pipeline, IngestionRateLimiter $limiter): int
    {
        $source = (string) $this->argument('source');

        if ($limiter->tooManyAttempts($source)) {
            $this->warn(sprintf(
                'Rate limit reached for [%s]. Retry in %ds.',
                $source,
                $limiter->availableIn($source)
            ));

            return IngestionRateLimiter::THROTTLED_EXIT_CODE;
        }

        $payloads = $this->loadPayloads();
        if ($payloads === null) {
            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $payloads = array_slice($payloads, 0, $limit);
        }

        $outcome = $limiter->attempt(
            $source,
            fn () => $pipeline->ingestMany($source, $payloads)
        );

        /** @var array<string, mixed> $result */
        $result = $outcome['result'];

        $this->info(sprintf(
            'Ingested=%d updated=%d skipped=%d failed=%d',
            $result['ingested'],
            $result['updated'],
            $result['skipped'],
            $result['failed']
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function loadPayloads(): ?array
    {
        $batchFile = $this->option('batch');
        if ($batchFile === null || $batchFile === '') {
            return [];
        }

        $path = (string) $batchFile;
        if (! is_file($path)) {
            $this->error("Batch file not found: {$path}");

            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            $this->error('Batch file must contain a JSON array of payloads.');

            return null;
        }

        return array_values($decoded);
    }
}