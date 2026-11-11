<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\Talent\Screening\V3\Contracts\SourceAuthorityInterface;
use App\Services\Talent\Screening\V3\Contracts\FactIsolationInterface;
use App\Services\Talent\Screening\V3\Contracts\CrossValidationInterface;
use App\Services\Talent\Screening\V3\Contracts\ConflictResolutionInterface;
use App\Services\Talent\Screening\V3\Contracts\ScoringInterface;
use App\Services\Talent\Screening\V3\Contracts\CuratedSnippetInterface;
use App\Services\Talent\Screening\V3\Contracts\VerificationEngineInterface;
use App\Services\Talent\Screening\V3\Contracts\SimaScreeningAdapterInterface;
use App\Services\Talent\Screening\V3\SourceAuthorityService;
use App\Services\Talent\Screening\V3\FactIsolationService;
use App\Services\Talent\Screening\V3\CrossValidationService;
use App\Services\Talent\Screening\V3\ConflictResolutionService;
use App\Services\Talent\Screening\V3\ScoringService;
use App\Services\Talent\Screening\V3\CuratedSnippetService;
use App\Services\Talent\Screening\V3\VerificationEngine;
use App\Services\Talent\Screening\V3\Adapter\SimaScreeningAdapter;
use App\Services\Talent\Screening\V3\Security\ScreeningSecurityService;

class ScreeningV3ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SourceAuthorityInterface::class, SourceAuthorityService::class);
        $this->app->singleton(FactIsolationInterface::class, FactIsolationService::class);
        $this->app->singleton(CrossValidationInterface::class, CrossValidationService::class);
        $this->app->singleton(ConflictResolutionInterface::class, ConflictResolutionService::class);
        $this->app->singleton(ScoringInterface::class, ScoringService::class);
        $this->app->singleton(CuratedSnippetInterface::class, CuratedSnippetService::class);
        $this->app->singleton(VerificationEngineInterface::class, VerificationEngine::class);
        $this->app->singleton(SimaScreeningAdapterInterface::class, SimaScreeningAdapter::class);
        $this->app->singleton(ScreeningSecurityService::class, ScreeningSecurityService::class);
    }

    public function boot(): void
    {
        //
    }
}
