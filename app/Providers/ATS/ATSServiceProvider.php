<?php

namespace App\Providers\ATS;

use Illuminate\Support\ServiceProvider;

class ATSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Modules\ATS\Services\Screening\ScreeningOrchestrator::class, function ($app) {
            return new \App\Modules\ATS\Services\Screening\ScreeningOrchestrator(
                $app->make(\App\Services\AI\Agents\GenericScreeningEngine::class),
                $app->make(\App\Services\Talent\CandidateSourceFactory::class),
            );
        });

        $this->app->singleton(\App\Modules\ATS\Services\Shortlist\ShortlistGenerator::class, function ($app) {
            return new \App\Modules\ATS\Services\Shortlist\ShortlistGenerator(
                $app->make(\App\Services\AI\Agents\GenericScreeningEngine::class),
            );
        });

        $this->app->singleton(\App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator::class, function ($app) {
            return new \App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator(
                $app->make(\App\Services\Talent\CandidateSourceFactory::class),
            );
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../Modules/ATS/database/migrations');
    }
}
