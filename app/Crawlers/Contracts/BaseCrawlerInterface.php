<?php

declare(strict_types=1);

namespace App\Crawlers\Contracts;

interface BaseCrawlerInterface
{
    public function getSource(): string;

    public function isHealthy(): bool;

    public function getLastError(): ?string;

    public function getLastFetch(): array|null;

    public function setEnabledByController(bool $enabled): void;

    public function startCrawl(string $query, string $location, array $skills): void;

    public function fetchCandidates(): array;
}