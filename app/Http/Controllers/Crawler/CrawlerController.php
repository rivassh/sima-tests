<?php

declare(strict_types=1);

namespace App\Http\Controllers\Crawler;

use App\Crawlers\Contracts\CrawlerException;
use App\Crawlers\DTO\JobDataDTO;
use App\Database\Models\JobData;
use App\Database\Repositories\JobRepository;
use App\Services\Talent\Crawlers\JobinjaCrawler;
use App\Services\Talent\Crawlers\JobVisionCrawler;
use App\Services\Talent\Crawlers\LinkedinCrawler;

/**
 * Controller for managing crawler operations in the operations dashboard.
 * Uses real crawler service instances with proper error handling.
 */
class CrawlerController
{
    protected $jobRepository;
    protected JobVisionCrawler $jobvisionCrawler;
    protected JobinjaCrawler $jobinjaCrawler;
    protected LinkedinCrawler $linkedinCrawler;

    public function __construct(?JobRepository $jobRepository = null)
    {
        $this->jobRepository = $jobRepository ?? new JobRepository();
        $this->jobvisionCrawler  = app(JobVisionCrawler::class);
        $this->jobinjaCrawler    = app(JobinjaCrawler::class);
        $this->linkedinCrawler   = app(LinkedinCrawler::class);
    }

    /**
     * Display the crawler dashboard.
     */
    public function index(): array
    {
        $stats = $this->jobRepository->getStats();
        $recentJobs = array_slice(array_values($this->jobRepository->findAll(1, 10)), 0, 5);

        return [
            'crawlers' => $this->status(),
            'stats' => $stats,
            'recent_jobs' => array_map(fn($j) => $j->toArray(), $recentJobs),
        ];
    }

    /**
     * Trigger a crawl for a specific source with retry logic.
     */
    public function trigger(array $params = []): array
    {
        $source = $params['source'] ?? '';

        // Validate source
        if ($source === 'jobvision') {
            $crawler = $this->jobvisionCrawler;
        } elseif ($source === 'jobinja') {
            $crawler = $this->jobinjaCrawler;
        } elseif ($source === 'linkedin') {
            $crawler = $this->linkedinCrawler;
        } else {
            return [
                'success' => false,
                'error' => "Unknown crawler source: {$source}",
            ];
        }

        if (!$crawler->isHealthy()) {
            return [
                'success' => false,
                'error' => "Crawler {$source} is disabled",
            ];
        }

        $this->runCrawlWithRetry($crawler, $params);

        return [
            'success' => true,
            'source' => $source,
            'message' => "Crawl triggered for {$source}",
        ];
    }

    /**
     * Get crawler status.
     */
    public function status(): array
    {
        $crawlers = [];

        foreach (['jobvision', 'jobinja', 'linkedin'] as $name) {
            $enabled = match($name) {
                'jobvision' => true,
                'jobinja' => true,
                'linkedin' => false,
            };

            $crawlers[$name] = [
                'name' => $name,
                'enabled' => $enabled,
                'status' => $enabled ? 'active' : 'inactive',
            ];
        }

        return ['crawlers' => $crawlers, 'stats' => $this->jobRepository->getStats()];
    }

    public function enable(array $params = []): array
    {
        $source = $params['source'] ?? '';

        if ($source === 'jobvision') {
            $this->jobvisionCrawler->setEnabledByController(true);
        } elseif ($source === 'jobinja') {
            $this->jobinjaCrawler->setEnabledByController(true);
        } else {
            return ['success' => false, 'error' => "Unknown crawler source: {$source}"];
        }

        return ['success' => true, 'message' => "Crawler {$source} enabled"];
    }

    public function disable(array $params = []): array
    {
        $source = $params['source'] ?? '';

        if ($source === 'jobvision') {
            $this->jobvisionCrawler->setEnabledByController(false);
        } elseif ($source === 'jobinja') {
            $this->jobinjaCrawler->setEnabledByController(false);
        } else {
            return ['success' => false, 'error' => "Unknown crawler source: {$source}"];
        }

        return ['success' => true, 'message' => "Crawler {$source} disabled"];
    }

    public function recent(array $params = []): array
    {
        $limit = (int)($params['limit'] ?? 10);
        $jobs = array_values($this->jobRepository->findAll(1, $limit));

        return [
            'jobs' => array_map(fn($j) => $j->toArray(), $jobs),
            'total' => $this->jobRepository->count(),
        ];
    }

    /**
     * Run a crawl with retry logic and error handling.
     */
    protected function runCrawlWithRetry(BaseCrawlerInterface $crawler, array $params): void
    {
        $maxRetries = 3;
        $lastError = null;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $crawler->startCrawl(
                    query: $params['query'] ?? '',
                    location: $params['location'] ?? 'Tehran',
                    skills: $params['skills'] ?? []
                );

                $fetchData = $crawler->fetchCandidates();
                $this->saveCandidates($crawler, $fetchData);
                $lastError = null;
                break;
            } catch (\App\Crawlers\Exceptions\CrawlerException $e) {
                $lastError = $e->getMessage() . " (attempt {$attempt}/{$maxRetries})";
            } catch (\Throwable $e) {
                $lastError = $e->getMessage() . " (attempt {$attempt}/{$maxRetries})";
                break; // Don't retry on unexpected errors
            }

            if ($attempt < $maxRetries) {
                usleep(100000); // 100ms sleep between retries
            }
        }

        $crawler->setLastError($lastError ?? 'Crawl completed');
    }

    /**
     * Save fetched candidate data to the database.
     */
    protected function saveCandidates($crawler, array $data): void
    {
        foreach ($data as $candidate) {
            $dto = new \App\Crawlers\DTO\JobDataDTO($candidate);

            $jobData = new JobData([
                'external_id' => $dto->getExternalId(),
                'title' => $dto->getTitle(),
                'company' => $dto->getCompany(),
                'source' => $crawler->getSource(),
                'location' => $dto->getLocation(),
                'description' => $dto->getDescription(),
                'skills' => json_encode($dto->getSkills()),
                'experience_years' => $dto->getExperienceYears(),
                'employment_type' => $dto->getEmploymentType(),
                'salary_min' => $dto->getSalaryMin(),
                'salary_max' => $dto->getSalaryMax(),
                'currency' => $dto->getCurrency(),
                'education_level' => $dto->getEducationLevel(),
                'source_url' => '',
                'posted_date' => new \DateTimeImmutable(),
                'hash' => hash('sha256', $dto->getExternalId() . '_' . $crawler->getSource()),
            ]);

            $this->jobRepository->save($jobData);
        }
    }
}
