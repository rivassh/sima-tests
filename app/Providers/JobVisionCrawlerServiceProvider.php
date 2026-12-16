<?php

namespace App\Providers;

use App\Repositories\CacheJobVisionTokenRepository;
use App\Repositories\JobVisionTokenRepository;
use App\Services\Talent\Crawlers\JobVisionApiClient;
use App\Services\Talent\Crawlers\JobVisionApplicationCrawler;
use App\Services\Talent\Crawlers\JobVisionClient;
use App\Services\Talent\Crawlers\JobVisionCollectionService;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use App\Services\Talent\Crawlers\JobVisionSource;
use App\Services\Talent\Crawlers\JobVisionTokenRefresher;
use Illuminate\Support\ServiceProvider;

/**
 * JobVisionCrawlerServiceProvider
 *
 * Wires the JobVision crawler stack (ported from cchat) into ســـیــمـا.
 */
class JobVisionCrawlerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(JobVisionTokenRepository::class, CacheJobVisionTokenRepository::class);
        $this->app->singleton(JobVisionTokenRefresher::class);
        $this->app->singleton(JobVisionApiClient::class);
        $this->app->singleton(JobVisionClient::class);
        $this->app->singleton(JobVisionCollectionService::class);
        $this->app->singleton(JobVisionProgressTracker::class);
        $this->app->singleton(JobVisionApplicationCrawler::class);
        $this->app->singleton(JobVisionSource::class);
    }
}
