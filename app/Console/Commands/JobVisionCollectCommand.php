<?php

namespace App\Console\Commands;

use App\Services\Talent\Crawlers\JobVisionApplicationCrawler;
use App\Services\Talent\Crawlers\JobVisionCollectionService;
use Illuminate\Console\Command;

/**
 * Collects job posts (and optionally their applicants) from the JobVision
 * employer API into ســـیــمـا's `job_posts` / `candidates` tables.
 */
class JobVisionCollectCommand extends Command
{
    protected $signature = 'jobvision:collect
                            {--applications : Also crawl applicants for each collected job post}
                            {--job-post= : Crawl applications for a single job post external id}
                            {--max-pages=0 : Stop after N pages (0 = no limit)}';

    protected $description = 'Collect job posts from the JobVision employer API into the database';

    public function handle(
        JobVisionCollectionService $collectionService,
        JobVisionApplicationCrawler $applicationCrawler
    ): int {
        $this->info('Collecting job posts from JobVision API...');

        $result = $collectionService->collect();

        if (! ($result['success'] ?? false)) {
            $this->error('Job post collection failed: '.($result['error'] ?? 'unknown error'));

            if ($result['token_expired'] ?? false) {
                $this->line('Refresh the token securely with: php artisan jobvision:set-token (hidden prompt) or reload JOBVISION_AUTH_TOKEN and run php artisan jobvision:set-token --from-env.');
            }

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Collected %d job posts across %d page(s) (complete: %s).',
            $result['item_count'] ?? 0,
            $result['page_count'] ?? 0,
            ($result['is_complete'] ?? false) ? 'yes' : 'no'
        ));

        if ($jobPostId = $this->option('job-post')) {
            $crawl = $applicationCrawler->crawlApplications($jobPostId);

            if (! ($crawl['success'] ?? false)) {
                $this->error('Application crawl failed: '.($crawl['error'] ?? 'unknown error'));

                return self::FAILURE;
            }

            $this->info(sprintf('Stored %d applicants for job post %s.', $crawl['count'] ?? 0, $jobPostId));

            return self::SUCCESS;
        }

        if ($this->option('applications')) {
            $crawl = $applicationCrawler->crawlAllApplications();

            $this->info(sprintf(
                'Applicant crawl finished: %d stored, %d failed.',
                $crawl['total_stored'] ?? 0,
                $crawl['total_failed'] ?? 0
            ));
        }

        return self::SUCCESS;
    }
}
