<?php

namespace App\Http\Controllers\Crawler;

use App\Database\Models\JobData;
use App\Database\Repositories\JobRepository;

/**
 * Controller for managing crawler operations in the operations dashboard.
 *
 * @package App\Http\Controllers\Crawler
 */
class CrawlerController
{
    /** @var JobRepository */
    protected $jobRepository;

    /** @var array<string, mixed> Crawler configurations */
    protected $crawlers;

    /**
     * Constructor.
     *
     * @param JobRepository|null $jobRepository Optional repository injection
     * @param array<string, mixed>|null $crawlers Optional crawler configs
     */
    public function __construct(?JobRepository $jobRepository = null, ?array $crawlers = null)
    {
        $this->jobRepository = $jobRepository ?? new JobRepository();
        $this->crawlers = $crawlers ?? [
            'jobvision' => [
                'name' => 'JobVision',
                'enabled' => true,
                'url' => 'https://jobvision.example.com',
                'status' => 'idle',
            ],
            'jobinja' => [
                'name' => 'Jobinja',
                'enabled' => true,
                'url' => 'https://jobinja.example.com',
                'status' => 'idle',
            ],
            'linkedin' => [
                'name' => 'LinkedIn',
                'enabled' => false,
                'url' => 'https://linkedin.example.com',
                'status' => 'idle',
            ],
        ];
    }

    /**
     * Display the crawler dashboard.
     *
     * @param array<string, mixed> $params Optional params
     * @return array
     */
    public function index(array $params = []): array
    {
        $stats = $this->jobRepository->getStats();

        $recentJobs = array_slice(array_values($this->jobRepository->findAll(1, 10)), 0, 5);

        return [
            'crawlers' => $this->crawlers,
            'stats' => $stats,
            'recent_jobs' => array_map(fn($j) => $j->toArray(), $recentJobs),
        ];
    }

    /**
     * Trigger a crawl for a specific source.
     *
     * @param array<string, mixed> $params Expected keys: 'source', 'query', etc.
     * @return array
     */
    public function trigger(array $params = []): array
    {
        $source = $params['source'] ?? '';

        if (!isset($this->crawlers[$source])) {
            return [
                'success' => false,
                'error' => "Unknown crawler source: {$source}",
            ];
        }

        $crawler = $this->crawlers[$source];
        if (!$crawler['enabled']) {
            return [
                'success' => false,
                'error' => "Crawler {$source} is disabled",
            ];
        }

        $this->crawlers[$source]['status'] = 'running';

        $jobId = hash('sha256', $source . time() . ($params['query'] ?? ''));
        $jobData = new JobData([
            'external_id' => $jobId,
            'title' => $params['title'] ?? "Crawl from {$crawler['name']}",
            'company' => $crawler['name'],
            'source' => $source,
            'location' => $params['location'] ?? 'Tehran',
            'description' => $params['description'] ?? "Crawled job from {$crawler['name']}",
            'skills' => $params['skills'] ?? [],
            'experience_years' => $params['experience_years'] ?? 0,
            'employment_type' => $params['employment_type'] ?? 'full-time',
            'salary_min' => $params['salary_min'] ?? null,
            'salary_max' => $params['salary_max'] ?? null,
            'currency' => $params['currency'] ?? 'IRR',
            'education_level' => $params['education_level'] ?? '',
            'source_url' => $crawler['url'] . '/' . ($params['query'] ?? 'jobs'),
            'posted_date' => new \DateTimeImmutable(),
            'hash' => hash('sha256', $jobId . $source),
        ]);

        $this->jobRepository->save($jobData);
        $this->crawlers[$source]['status'] = 'idle';

        return [
            'success' => true,
            'source' => $source,
            'job_id' => $jobId,
            'message' => "Crawl triggered for {$crawler['name']}",
        ];
    }

    /**
     * Get crawler status.
     *
     * @param array<string, mixed> $params Optional params
     * @return array
     */
    public function status(array $params = []): array
    {
        $statuses = [];
        foreach ($this->crawlers as $name => $config) {
            $statuses[$name] = [
                'name' => $config['name'],
                'enabled' => $config['enabled'],
                'status' => $config['status'],
                'url' => $config['url'],
            ];
        }

        return [
            'crawlers' => $statuses,
            'stats' => $this->jobRepository->getStats(),
        ];
    }

    /**
     * Enable a crawler.
     *
     * @param array<string, mixed> $params Expected key: 'source'
     * @return array
     */
    public function enable(array $params = []): array
    {
        $source = $params['source'] ?? '';

        if (!isset($this->crawlers[$source])) {
            return [
                'success' => false,
                'error' => "Unknown crawler source: {$source}",
            ];
        }

        $this->crawlers[$source]['enabled'] = true;

        return [
            'success' => true,
            'message' => "Crawler {$source} enabled",
        ];
    }

    /**
     * Disable a crawler.
     *
     * @param array<string, mixed> $params Expected key: 'source'
     * @return array
     */
    public function disable(array $params = []): array
    {
        $source = $params['source'] ?? '';

        if (!isset($this->crawlers[$source])) {
            return [
                'success' => false,
                'error' => "Unknown crawler source: {$source}",
            ];
        }

        $this->crawlers[$source]['enabled'] = false;

        return [
            'success' => true,
            'message' => "Crawler {$source} disabled",
        ];
    }

    /**
     * Get recent crawl results.
     *
     * @param array<string, mixed> $params Optional params (expected key: 'limit')
     * @return array
     */
    public function recent(array $params = []): array
    {
        $limit = (int)($params['limit'] ?? 10);
        $jobs = array_values($this->jobRepository->findAll(1, $limit));

        return [
            'jobs' => array_map(fn($j) => $j->toArray(), $jobs),
            'total' => $this->jobRepository->count(),
        ];
    }
}