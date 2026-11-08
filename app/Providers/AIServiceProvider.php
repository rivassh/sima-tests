<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\AI\Agents\GenericScreeningEngine;
use App\Services\Talent\CandidateSourceFactory;

/**
 * AI Service Provider.
 *
 * Binds the LLM client implementations to the service container
 * for dependency injection throughout the application.
 *
 * @package App\Providers
 */
class AIServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register(): void
    {
        $this->app->bind(LLMClientInterface::class, function ($app) {
            return new MimoAdapterClient(
                baseUrl: config('llm.base_url', 'http://localhost:8000'),
                apiKey: config('llm.api_key', '')
            );
        });

        $this->app->bind(GenericScreeningEngine::class, function ($app) {
            return new GenericScreeningEngine(
                $app->make(LLMClientInterface::class),
                $app->make(CandidateSourceFactory::class)
            );
        });
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot(): void
    {
        // Publish configuration
        $this->publishes([
            __DIR__ . '/../config/llm.php' => config_path('llm.php'),
        ], 'llm-config');

        // Load AI routes
        $this->loadRoutesFrom(__DIR__ . '/../Http/routes/ai.php');
    }
}