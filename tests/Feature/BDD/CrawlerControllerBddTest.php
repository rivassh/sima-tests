<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Http\Controllers\Crawler\CrawlerController;
use App\Crawlers\Exceptions\CrawlerException;
use Tests\TestCase;

class CrawlerControllerBddTest extends TestCase
{
    public function test_crawler_controller_returns_status_for_all_sources(): void
    {
        $controller = new CrawlerController();
        $result = $controller->status();

        $this->assertArrayHasKey('crawlers', $result);
        $this->assertArrayHasKey('jobvision', $result['crawlers']);
        $this->assertArrayHasKey('jobinja', $result['crawlers']);
        $this->assertArrayHasKey('linkedin', $result['crawlers']);
    }

    public function test_crawler_controller_returns_success_for_unknown_source(): void
    {
        $controller = new CrawlerController();

        $result = $controller->trigger(['source' => 'unknown']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Unknown crawler source', $result['error']);
    }

    public function test_crawler_controller_respects_disabled_source(): void
    {
        $controller = new CrawlerController();

        $result = $controller->trigger(['source' => 'linkedin', 'query' => 'mechanical']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('disabled', $result['error']);
    }
}