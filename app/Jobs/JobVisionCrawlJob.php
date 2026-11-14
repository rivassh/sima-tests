<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Talent\Crawlers\JobVisionCollectionService;
use App\Services\Talent\Crawlers\JobVisionApplicationCrawler;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * JobVisionCrawlJob
 *
 * Queued job for collecting JobVision job posts and their applications.
 * This offloads the heavy synchronous processing from the HTTP request lifecycle.
 *
 * The job updates the progress tracker throughout execution so the chat UI
 * can poll GET /api/v1/chat/collect/status and see live progress.
 *
 * @package App\Jobs
 */
class JobVisionCrawlJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Number of attempts before marking as failed */
    public int $tries = 3;

    /** @var int Timeout in seconds (10 minutes) */
    public int $timeout = 600;

    /** @var int How long the uniqueness lock is held (seconds) */
    public int $uniqueFor = 3600;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Unique job id so a second sync cannot run while one is in flight.
     */
    public function uniqueId(): string
    {
        return 'jobvision-crawl';
    }

    /**
     * Execute the job.
     *
     * @return array{job_posts: array, applications: array}
     */
    public function handle(
        JobVisionCollectionService $collectionService,
        JobVisionApplicationCrawler $applicationCrawler,
        JobVisionProgressTracker $progressTracker
    ): array {
        $progressTracker->start();

        try {
            // Phase 1: Collect job posts
            Log::info('JobVisionCrawlJob: Starting job post collection');
            $jobPosts = $collectionService->collect();

            if (! ($jobPosts['success'] ?? false)) {
                $error = $jobPosts['error'] ?? 'Job post collection failed';
                $progressTracker->finishFailure($error, $jobPosts);
                Log::error('JobVisionCrawlJob: Job post collection failed', ['error' => $error]);
                throw new \RuntimeException($error);
            }

            Log::info('JobVisionCrawlJob: Job post collection complete', [
                'page_count' => $jobPosts['page_count'] ?? 0,
                'item_count' => $jobPosts['item_count'] ?? 0,
            ]);

            // Phase 2: Crawl applications for all job posts
            // The application crawler will update progress internally
            Log::info('JobVisionCrawlJob: Starting application crawl');
            $applications = $applicationCrawler->crawlAllApplications();

            if (! ($applications['success'] ?? false)) {
                $error = $applications['error'] ?? 'Application crawl failed';
                $progressTracker->finishFailure($error, $jobPosts);
                Log::error('JobVisionCrawlJob: Application crawl failed', ['error' => $error]);
                throw new \RuntimeException($error);
            }

            $failedApplications = (int) ($applications['total_failed'] ?? 0);
            $complete = (bool) ($jobPosts['is_complete'] ?? false) && $failedApplications === 0;

            $result = [
                'success' => true,
                'job_posts' => [
                    'count' => $jobPosts['item_count'] ?? 0,
                    'page_count' => $jobPosts['page_count'] ?? 0,
                ],
                'applications' => [
                    'stored' => $applications['total_stored'] ?? 0,
                    'failed' => $failedApplications,
                ],
                'complete' => $complete,
            ];

            $progressTracker->finishSuccess($result);
            Log::info('JobVisionCrawlJob: Complete', $result);

            return $result;
        } catch (\Throwable $e) {
            $progressTracker->finishFailure($e->getMessage(), []);
            Log::error('JobVisionCrawlJob: Fatal error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('JobVisionCrawlJob: Job failed permanently', [
            'error' => $exception->getMessage(),
        ]);
    }
}