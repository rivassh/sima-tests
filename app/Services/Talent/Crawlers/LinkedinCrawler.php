<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers;

use App\Crawlers\Contracts\BaseCrawlerInterface;
use App\Crawlers\Exceptions\CrawlerException;
use Illuminate\Support\Facades\Http;

/**
 * Crawler that fetches candidate data from LinkedIn.
 * Uses HTTP client for API calls; auth via OAuth2 token.
 */
class LinkedinCrawler implements BaseCrawlerInterface
{
    private string $source = 'linkedin';
    private bool $enabled = false;
    private int $maxRetries = 3;
    private ?string $lastError = null;

    public function getSource(): string
    {
        return $this->source;
    }

    public function isHealthy(): bool
    {
        return $this->enabled;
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
            $response = Http::timeout(30)->withToken(config('services.linkedin.token'))
                ->get('https://api.linkedin.com/v2/people-search', [
                    'keywords' => 'mechanical engineer',
                ]);

            if (!$response->successful()) {
                throw new CrawlerException('LinkedIn API returned status: ' . $response->status());
            }

            return $response->json('elements') ?? [];
        } catch (CrawlerException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new CrawlerException('LinkedIn fetch error: ' . $e->getMessage(), 0, $e);
        }
    }

    public function setLastError(?string $error): void
    {
        $this->lastError = $error;
    }
}