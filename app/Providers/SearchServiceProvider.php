<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Adapters\ElasticsearchAdapter;
use App\Services\Search\Adapters\NoOpElasticsearchAdapter;
use App\Services\Search\Services\SearchService;
use App\Services\Search\Schema\IndexSchemaFactory;

/**
 * Search Service Provider.
 *
 * Binds the Elasticsearch client, schema factory, and search service
 * to the service container for dependency injection.
 *
 * @package App\Providers
 */
class SearchServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register(): void
    {
        // Bind Elasticsearch client interface — falls back to NoOp adapter if ES package unavailable
        $this->app->singleton(ElasticsearchClientInterface::class, function ($app) {
            try {
                return new ElasticsearchAdapter(
                    config('elasticsearch')
                );
            } catch (\Throwable $e) {
                return new NoOpElasticsearchAdapter(config('elasticsearch'));
            }
        });

        // Bind schema factory
        $this->app->singleton(\App\Services\Search\Schema\IndexSchemaFactory::class, function ($app) {
            return new \App\Services\Search\Schema\IndexSchemaFactory();
        });

        // Bind candidate indexer (ETL side: rows -> sima_candidates)
        $this->app->singleton(\App\Services\Search\CandidateIndexer::class, function ($app) {
            return new \App\Services\Search\CandidateIndexer(
                $app->make(ElasticsearchClientInterface::class),
                $app->make(\App\Services\Search\Schema\IndexSchemaFactory::class)
            );
        });

        // Bind search service
        $this->app->singleton(\App\Services\Search\Services\SearchService::class, function ($app) {
            return new \App\Services\Search\Services\SearchService(
                $app->make(ElasticsearchClientInterface::class),
                $app->make(\App\Services\Search\Schema\IndexSchemaFactory::class)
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
            __DIR__ . '/../config/elasticsearch.php' => config_path('elasticsearch.php'),
        ], 'elasticsearch-config');
    }
}