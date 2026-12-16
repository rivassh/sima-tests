<?php

namespace App\Providers\Assessment;

use Illuminate\Support\ServiceProvider;

class AssessmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Modules\Assessment\Services\AssessmentSchedulingService::class, function ($app) {
            return new \App\Modules\Assessment\Services\AssessmentSchedulingService();
        });

        $this->app->singleton(\App\Modules\Assessment\Services\AssessmentScoringService::class, function ($app) {
            return new \App\Modules\Assessment\Services\AssessmentScoringService();
        });

        $this->app->singleton(\App\Modules\Assessment\Services\AssessmentTemplateService::class, function ($app) {
            return new \App\Modules\Assessment\Services\AssessmentTemplateService();
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../Modules/Assessment/database/migrations');
    }
}