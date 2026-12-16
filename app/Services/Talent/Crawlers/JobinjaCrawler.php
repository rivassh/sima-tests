<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers;

use App\Crawlers\Contracts\BaseCrawlerInterface;
use App\Crawlers\Exceptions\CrawlerException;
use Illuminate\Support\Facades\Http;

/**
 * Crawler that fetches job data from Jobinja API.
 */
class JobinjaCrawler implements BaseCrawlerInterface
{
    private string $source = 'jobinja';
    private bool $enabled = true;
    private int $maxRetries = 3;
    private ?string $lastError = null;

    public function getSource(): string
    {
        return $this->source;
    }

    public function isHealthy(): bool
    {
        try {
            return $this->enabled;
        } catch (\Throwable $e) {
            throw new CrawlerException('Jobinja health check failed', 0, $e);
        }
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getLastFetch(): array|null
    {
        return null;
    }

    public function setEnabledByController(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function startCrawl(string $query = '', string $location = 'Tehran', array $skills = []): void
    {
        $this->lastError = null;
    }

    public function fetchCandidates(): array
    {
        try {
            $response = Http::timeout(30)->get('https://jobinja.ir/api/candidates', [
                'q' => 'mechanical engineer',
            ]);

            if (!$response->successful()) {
                throw new CrawlerException('Jobinja API returned status: ' . $response->status());
            }

            return $response->json('candidates') ?? [];
        } catch (CrawlerException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new CrawlerException('Jobinja fetch error: ' . $e->getMessage(), 0, $e);
        }
    }

    public function setLastError(?string $error): void
    {
        $this->lastError = $error;
    }
}