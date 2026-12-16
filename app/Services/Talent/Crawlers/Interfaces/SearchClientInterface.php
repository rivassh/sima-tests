<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers\Interfaces;

interface SearchClientInterface
{
    public function fetchPages(string $query, int $pageSize = 20): array;

    // Returns: array of pages; each page is array of raw items
}