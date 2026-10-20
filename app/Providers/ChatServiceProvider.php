<?php

namespace App\Providers;

use App\Modules\Chat\Adapters\MimoAdapterChatProvider;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Rag\DatabaseRetrieval;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\PromptBuilder;
use Illuminate\Support\ServiceProvider;

class ChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind chat LLM provider (mimo-adapter by default, OpenRouter direct as fallback)
        $this->app->bind(ChatProviderInterface::class, function ($app) {
            $baseUrl = config('llm.base_url', 'http://localhost:8000');
            $apiKey = config('llm.api_key', '');

            return new MimoAdapterChatProvider(baseUrl: $baseUrl, apiKey: $apiKey);
        });

        // Bind RAG retriever
        $this->app->bind(RagRetrieverInterface::class, DatabaseRetrieval::class);

        // Bind intent parser
        $this->app->bind(IntentParser::class, function () {
            return new IntentParser();
        });

        // Bind prompt builder
        $this->app->bind(PromptBuilder::class, function ($app) {
            return new PromptBuilder($app->make(RagRetrieverInterface::class));
        });

        // Bind ChatQueryService (orchestrator)
        $this->app->bind(ChatQueryService::class, function ($app) {
            return new ChatQueryService(
                llmProvider: $app->make(ChatProviderInterface::class),
                intentParser: $app->make(IntentParser::class),
                promptBuilder: $app->make(PromptBuilder::class),
                retriever: $app->make(RagRetrieverInterface::class),
            );
        });
    }

    public function boot(): void
    {
        // Routes are registered in routes/ui/api.php (inside the v1 API group),
        // consistent with the rest of the application.
        $this->loadMigrationsFrom(__DIR__ . '/../Modules/Chat/database/migrations');

        $this->commands([
            \App\Modules\Chat\Console\Commands\ChatEvaluationCommand::class,
        ]);
    }
}
