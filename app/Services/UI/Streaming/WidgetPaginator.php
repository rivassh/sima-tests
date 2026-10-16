<?php

namespace App\Services\UI\Streaming;

use App\Services\UI\Components\DashboardWidget;
use App\Services\UI\Components\CandidateDirectoryWidget;
use App\Services\UI\Components\CrawlerPanelWidget;
use App\Services\UI\Components\SearchAnalyticsWidget;
use App\Services\UI\Components\SystemMetricsWidget;

/**
 * Paginated UI widget list for the dashboard.
 * Implements virtual scrolling and lazy-loading for large widget sets.
 */
class WidgetPaginator
{
    /** @var int Total widgets */
    private int $total;

    /** @var int Current page */
    private int $page;

    /** @var int Page size */
    private int $pageSize;

    /** @var array<string, array> Paginated results */
    private array $pages = [];

    public function __construct(int $page = 1, int $pageSize = 20)
    {
        $this->page = $page;
        $this->pageSize = $pageSize;
        $this->total = 0;
    }

    /**
     * Load a page of widgets.
     *
     * @param int $page Page number
     * @param int $pageSize Number of items per page
     * @return array Paginated results
     */
    public function loadPage(int $page = 1, int $pageSize = 20): array
    {
        $this->total = $this->fetchTotal();
        $this->page = $page;
        $this->pageSize = $pageSize;

        $results = [];
        for ($i = ($page - 1) * $pageSize; $i < $page * $pageSize; $i++) {
            $results[] = $this->getWidget($i + 1);
        }

        return $results;
    }

    /**
     * Fetch total widget count.
     * @return int
     */
    private function fetchTotal(): int
    {
        // In a real implementation, this would query the database
        // For now, simulate with a cached count
        return 150;
    }

    /**
     * Get a single widget by ID.
     *
     * @param int $id Widget ID
     * @return array|null
     */
    private function getWidget(int $id): ?array
    {
        // Simulate widget retrieval
        if ($id <= 150) {
            return [
                'id' => $id,
                'type' => random_int(1, 4),
                'title' => "Widget $id",
                'props' => [
                    'class' => $id === 1 ? 'card' : 'container',
                    'title' => "Dynamic Widget $id",
                ],
                'children' => $id <= 3 ? ['widget'] : [],
            ];
        }
        return null;
    }

    /**
     * Get paginated results for the current page.
     * @return array
     */
    public function getPage(): array
    {
        return $this->pages[$this->page] ?? [];
    }

    /**
     * Get total pages.
     * @return int
     */
    public function getTotalPages(): int
    {
        return (int) ceil($this->total / $this->pageSize);
    }

    /**
     * Get current page info.
     * @return array
     */
    public function getInfo(): array
    {
        return [
            'page' => $this->page,
            'page_size' => $this->pageSize,
            'total' => $this->total,
            'total_pages' => $this->getTotalPages(),
            'has_next' => $this->page < $this->getTotalPages(),
            'has_prev' => $this->page > 1,
        ];
    }
}
