<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Event emitted when a job crawl operation completes.
 *
 * @package App\Events
 */
class JobCrawled
{
    /**
     * The crawler source that produced the results.
     *
     * @var string
     */
    public string $source;

    /**
     * The search query used for the crawl.
     *
     * @var string
     */
    public string $query;

    /**
     * The number of jobs found in the crawl.
     *
     * @var int
     */
    public int $resultCount;

    /**
     * Create a new event instance.
     *
     * @param string $source Crawler source name
     * @param string $query Search query
     * @param int $resultCount Number of results
     */
    public function __construct(
        string $source,
        string $query,
        int $resultCount
    ) {
        $this->source = $source;
        $this->query = $query;
        $this->resultCount = $resultCount;
    }
}