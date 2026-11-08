<?php

declare(strict_types=1);

namespace App\Services\Talent\Caching;

use App\Database\Repositories\JobRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Caching layer for frequently accessed job data.
 *
 * Uses Laravel's Cache facade with configurable TTL.
 * Cache keys follow the pattern: <resource>:<params>
 */
class JobCacheService
{
    private const CACHE_PREFIX = 'jobs';
    private const DEFAULT_TTL = 300;

    private JobRepository $repository;
    private int $ttl;

    public function __construct(?JobRepository $repository = null, ?int $ttl = null)
    {
        $this->repository = $repository ?? new JobRepository();
        $this->ttl = $ttl ?? (int) config('cache.jobs_ttl', self::DEFAULT_TTL);
    }

    public function getJobs(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $cacheKey = $this->buildKey($page, $perPage, $filters);

        return Cache::remember($cacheKey, $this->ttl, function () use ($page, $perPage, $filters) {
            return $this->repository->findAll($page, $perPage, $filters);
        });
    }

    public function getStats(): array
    {
        return Cache::remember('jobs:stats', $this->ttl, function () {
            return $this->repository->getStats();
        });
    }

    public function invalidate(): void
    {
        Cache::flush();
    }

    public function invalidateList(int $page = 1, int $perPage = 20, array $filters = []): void
    {
        Cache::forget($this->buildKey($page, $perPage, $filters));
    }

    private function buildKey(int $page, int $perPage, array $filters): string
    {
        $filterString = '';
        foreach ($filters as $key => $value) {
            $filterString .= ":{$key}=" . (is_array($value) ? implode(',', $value) : $value);
        }

        return self::CACHE_PREFIX . ":list:{$page}:{$perPage}{$filterString}";
    }
}