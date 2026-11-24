<?php

namespace App\Crawlers\Contracts;

/**
 * Interface for all crawler implementations.
 *
 * Defines the contract for talent acquisition crawlers that fetch
 * candidate profiles from various job boards (JobVision, Jobinja, LinkedIn).
 *
 * @package App\Crawlers\Contracts
 */
interface CrawlerInterface
{
    /**
     * Authenticate with the crawler's service.
     *
     * @param array<mixed, mixed> $credentials API credentials (API key, token, etc.)
     * @return bool True if authentication successful
     *
     * @throws \Exception If authentication fails
     */
    public function authenticate(array $credentials): bool;

    /**
     * Fetch candidates from the source.
     *
     * @param array<mixed, mixed> $filters Optional filters (skills, location, experience, etc.)
     * @param int $page Page number for pagination
     * @param int $pageSize Number of items per page
     * @return \Generator<array{success: bool, candidates: array, pagination: array, error?: string}>
     *         Yields paginated results
     *
     * @throws \Exception If the request fails
     */
    public function fetchCandidates(array $filters = [], int $page = 1, int $pageSize = 20): \Generator;

    /**
     * Normalize a raw candidate response into a standard DTO.
     *
     * @param array<mixed, mixed> $raw Raw response data from the source API
     * @return \App\Crawlers\DTO\JobDataDTO The normalized candidate data
     *
     * @throws \Exception If normalization fails
     */
    public function normalize(array $raw): \App\Crawlers\DTO\JobDataDTO;

    /**
     * Get the source name this crawler operates on.
     *
     * @return string Source identifier (e.g., 'jobvision', 'jobinja', 'linkedin')
     */
    public function getSource(): string;

    /**
     * Check if the crawler is healthy/available.
     *
     * @return bool True if the crawler is operational
     */
    public function isHealthy(): bool;

    /**
     * Get the last error message if the crawler failed.
     *
     * @return string|null Last error message, or null if no error
     */
    public function getLastError(): ?string;

    /**
     * Get the last successful fetch timestamp.
     *
     * @return \DateTimeInterface|null Last successful fetch time
     */
    public function getLastFetch(): ?\DateTimeInterface;
}