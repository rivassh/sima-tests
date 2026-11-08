<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers\LinkedIn;

use App\Models\Candidate;
use App\Services\Chat\Hashers\CanonicalHash;
use App\Services\Chat\Parsers\Normalizers\LinkedInResponseNormalizer;
use Illuminate\Support\Facades\Log;

/**
 * LinkedInCollectionService
 *
 * Orchestrates the LinkedIn SDUI collection pipeline:
 * fetch raw pages -> normalize -> upsert candidates by (external_id, source_key).
 */
class LinkedInCollectionService
{
    public function __construct(
        private LinkedInSDUIClient $client,
        private LinkedInResponseNormalizer $normalizer,
        private CanonicalHash $canonicalHash
    ) {}

    /**
     * Collect candidate profiles from LinkedIn SDUI into `candidates`.
     *
     * @param string $query Search query string
     * @param int $maxPages Maximum pages to fetch (0 = all available)
     *
     * @return array{success: bool, page_count?: int, item_count?: int, is_complete?: bool, error?: string}
     */
    public function collect(string $query, int $maxPages = 0): array
    {
        $pageSize = (int) config('services.linkedin.page_size', 20);
        $sourceKey = config('services.linkedin.source_key', 'linkedin');
        $pageCount = 0;
        $totalItems = 0;
        $isComplete = false;

        try {
            $pages = $this->client->fetchPages($query, $pageSize);

            if (empty($pages)) {
                return [
                    'success' => true,
                    'page_count' => 0,
                    'item_count' => 0,
                    'is_complete' => true,
                ];
            }

            foreach ($pages as $page) {
                if ($maxPages > 0 && $pageCount >= $maxPages) {
                    $isComplete = false;
                    break;
                }

                $pageCount++;
                $items = $this->processPage($page, $sourceKey);
                $totalItems += $items;

                if (count($page) < $pageSize) {
                    $isComplete = true;
                    break;
                }

                if ($maxPages > 0 && $pageCount >= $maxPages) {
                    $isComplete = true;
                    break;
                }
            }

            if ($pageCount >= count($pages)) {
                $isComplete = true;
            }

            return [
                'success' => true,
                'page_count' => $pageCount,
                'item_count' => $totalItems,
                'is_complete' => $isComplete,
            ];
        } catch (\Exception $e) {
            Log::error('LinkedIn collection failed', ['query' => $query, 'error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'page_count' => $pageCount,
                'item_count' => $totalItems,
            ];
        }
    }

    /**
     * Process a single page of raw LinkedIn items.
     *
     * @param array $items Raw LinkedIn SDUI profile items
     * @param string $sourceKey Source key for upsert
     *
     * @return int Number of items processed
     */
    private function processPage(array $items, string $sourceKey): int
    {
        $processed = 0;

        foreach ($items as $item) {
            try {
                $normalized = $this->normalizer->normalize($item);

                if (! isset($normalized['external_id']) || empty($normalized['external_id'])) {
                    Log::warning('Skipping LinkedIn item without external_id');

                    continue;
                }

                $this->upsertCandidate($normalized, $sourceKey);
                $processed++;
            } catch (\Exception $e) {
                Log::warning('Failed to process LinkedIn item', ['error' => $e->getMessage()]);
            }
        }

        return $processed;
    }

    /**
     * Upsert a normalized candidate by (external_id, source_key).
     */
    private function upsertCandidate(array $normalized, string $sourceKey): void
    {
        $externalId = (string) $normalized['external_id'];
        $hash = $this->canonicalHash->hash($normalized);

        $existing = Candidate::where('external_id', $externalId)
            ->where('source', $sourceKey)
            ->first();

        $attributes = [
            'full_name' => $normalized['full_name'] ?? null,
            'location' => $normalized['location'] ?? null,
            'source_url' => $normalized['profile_url'] ?? null,
            'hash' => $hash,
            'raw_profile' => $normalized,
            'skills' => $normalized['skills'] ?? null,
        ];

        if ($existing) {
            $existing->fill($attributes)->save();
        } else {
            Candidate::create($attributes + [
                'external_id' => $externalId,
                'source' => $sourceKey,
            ]);
        }
    }
}