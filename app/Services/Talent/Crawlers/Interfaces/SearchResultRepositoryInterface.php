<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers\Interfaces;

interface SearchResultRepositoryInterface
{
    public function upsert(array $normalized): void; // by (external_id, source_key)
}