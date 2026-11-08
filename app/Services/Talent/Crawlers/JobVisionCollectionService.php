<?php

namespace App\Services\Talent\Crawlers;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Models\JobPost;
use App\Services\Chat\Hashers\CanonicalHash;
use App\Services\Chat\Parsers\JobVisionResponseNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * JobVisionCollectionService
 *
 * Ported from cchat's JobVisionCollectionService, adapted to ســـیــمـا's schema.
 *
 * cchat kept three tables: job_posts_current (latest state), job_post_snapshots
 * (history) and job_post_changes (diff log). ســـیــمـا has a single `job_posts`
 * table, so the snapshot/change bookkeeping is folded into the upsert:
 * `content_hash` detects drift, `payload` keeps the raw normalized record.
 */
class JobVisionCollectionService
{
    public function __construct(
        private JobVisionClient $client,
        private JobVisionResponseNormalizer $normalizer,
        private CanonicalHash $canonicalHash,
        public readonly JobVisionProgressTracker $progressTracker = new JobVisionProgressTracker()
    ) {}

    /**
     * Collect job posts from the JobVision employer API into `job_posts`.
     *
     * @return array{success: bool, page_count?: int, item_count?: int, is_complete?: bool, error?: string, token_expired?: bool}
     */
    public function collect(): array
    {
        $pageSize = (int) $this->client->getPageSize();
        $pageNumber = 1;
        $totalPages = null;
        $totalItems = 0;
        $pageCount = 0;
        $isComplete = false;

        // Snapshot initial state: nothing processed yet; total unknown.
        $this->progressTracker->update(0, 0);

        try {
            while (true) {
                $response = $this->client->getJobPosts($pageNumber, $pageSize);

                if (! isset($response['data']) || ! is_array($response['data'])) {
                    throw new \RuntimeException('Invalid response structure: missing data array');
                }

                $items = $response['data']['listOfJobPostSummaries'] ?? [];
                $pageCount++;
                $itemsThisPageCount = count($items);
                $totalItems += $itemsThisPageCount;

                if (empty($items)) {
                    $isComplete = true;
                    break;
                }

                $this->processPage($items);

                if (isset($response['totalCount']) && is_numeric($response['totalCount'])) {
                    $totalPages = (int) ceil((float) $response['totalCount'] / $pageSize);
                }

                if (isset($response['tabsCount']) && is_numeric($response['tabsCount'])) {
                    $totalPages = min($totalPages ?? PHP_INT_MAX, (int) $response['tabsCount']);
                }

                // Persist progress after each page so the chat UI can poll.
                $remainingPages = ($totalPages !== null && $pageNumber <= $totalPages)
                    ? max(0, $totalPages - $pageNumber)
                    : 0;
                $this->progressTracker->update($totalItems, $remainingPages * $pageSize);

                if ($totalPages !== null && $pageNumber >= $totalPages) {
                    $isComplete = true;
                    break;
                }

                if ($itemsThisPageCount < $pageSize) {
                    $isComplete = true;
                    break;
                }

                $pageNumber++;
            }

            // Finalize: mark collection complete. The snapshot becomes
            // complete once all pages are done; stale reads carry forward an
            // in-flight marker until the key is cleared by the caller.
            $this->progressTracker->clear();

            return [
                'success' => true,
                'page_count' => $pageCount,
                'item_count' => $totalItems,
                'is_complete' => $isComplete,
            ];
        } catch (JobVisionTokenExpiredException $e) {
            Log::warning('Collection failed due to expired token');

            return [
                'success' => false,
                'error' => 'توکن JobVision منقضی شده است.',
                'page_count' => $pageCount,
                'item_count' => $totalItems,
                'token_expired' => true,
            ];
        } catch (\Exception $e) {
            Log::error('Collection failed', ['page' => $pageNumber, 'error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'page_count' => $pageCount,
                'item_count' => $totalItems,
            ];
        }
    }

    private function processPage(array $items): void
    {
        $sourceKey = config('services.jobvision.source_key', 'jobvision');

        foreach ($items as $item) {
            try {
                $normalized = $this->normalizer->normalize($item);

                if (! isset($normalized['external_id'])) {
                    Log::warning('Skipping item without external_id');

                    continue;
                }

                $this->upsertJobPost($normalized, $sourceKey);
            } catch (\Exception $e) {
                Log::warning('Failed to process item', ['error' => $e->getMessage()]);
            }
        }
    }

    private function upsertJobPost(array $normalized, string $sourceKey): void
    {
        $externalId = (string) $normalized['external_id'];
        $hash = $this->canonicalHash->hash($normalized);

        $existing = JobPost::where('external_id', $externalId)
            ->where('source', $sourceKey)
            ->first();

        $attributes = [
            'title' => $normalized['title'] ?? 'بدون عنوان',
            'company' => $normalized['company'] ?? null,
            'location' => $normalized['city_name'] ?? null,
            'description' => $normalized['description'] ?? null,
            'skills' => $normalized['skills'] ?? null,
            'experience_years' => $normalized['experience_years'] ?? null,
            'employment_type' => $normalized['employment_type'] ?? null,
            'status' => $this->mapStatus($normalized['status'] ?? null),
            'published_at' => $normalized['published_at'] ?? null,
            'content_hash' => $hash,
            'payload' => $normalized,
        ];

        if ($existing) {
            $existing->fill($attributes)->save();
        } else {
            JobPost::create($attributes + [
                'external_id' => $externalId,
                'source' => $sourceKey,
            ]);
        }
    }

    /**
     * Map JobVision status text onto ســـیــمـا's enum (active|closed|draft).
     */
    private function mapStatus(?string $status): string
    {
        if ($status === null) {
            return 'active';
        }

        $normalized = mb_strtolower($status, 'UTF-8');

        if (str_contains($normalized, 'بسته') || str_contains($normalized, 'منقضی') || str_contains($normalized, 'expired') || str_contains($normalized, 'closed')) {
            return 'closed';
        }

        if (str_contains($normalized, 'پیش') || str_contains($normalized, 'draft')) {
            return 'draft';
        }

        return 'active';
    }
}
