<?php

namespace App\Providers;

use App\Modules\Chat\Adapters\MimoAdapterChatProvider;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Contracts\EmbeddingProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Rag\CollectionRegistry;
use App\Modules\Chat\Rag\DatabaseRetrieval;
use App\Modules\Chat\Rag\DocumentChunker;
use App\Modules\Chat\Rag\HybridRetrieval;
use App\Modules\Chat\Rag\VectorRetrieval;
use App\Modules\Chat\Repositories\DatabaseConversationRepository;
use App\Modules\Chat\Repositories\DocumentChunkRepository;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\CollectionIndexer;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Services\Embedding\HashingEmbeddingProvider;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\JobProfileRegistry;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Tools\CandidatesTool;
use App\Modules\Chat\Tools\RenderDynamicUiTool;
use App\Modules\Chat\Tools\RetrieveContextTool;
use App\Modules\Chat\Tools\ScreenCandidateTool;
use App\Modules\Chat\Tools\ToolRegistry;
use Illuminate\Support\ServiceProvider;

class ChatServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register()
    {
        // LLM Provider
        $this->app->bind(ChatProviderInterface::class, function ($app) {
            return new MimoAdapterChatProvider(
                baseUrl: config('llm.base_url', env('LLM_BASE_URL', 'http://localhost:8000')),
                apiKey: config('llm.api_key', env('LLM_API_KEY', '')),
            );
        });

        // Collection Registry
        $this->app->bind(CollectionRegistryInterface::class, CollectionRegistry::class);

        // Conversation Repositories
        $this->app->bind(ConversationRepositoryInterface::class, DatabaseConversationRepository::class);
        $this->app->bind(DocumentChunkRepository::class, DocumentChunkRepository::class);

        // Embedding Provider
        $this->app->bind(EmbeddingProviderInterface::class, HashingEmbeddingProvider::class);

        // RAG components
        $this->app->bind(\App\Modules\Chat\Rag\CollectionIndexer::class, CollectionIndexer::class);
        $this->app->bind(\App\Modules\Chat\Rag\DatabaseRetrieval::class, DatabaseRetrieval::class);
        $this->app->bind(\App\Modules\Chat\Rag\DocumentChunker::class, DocumentChunker::class);
        $this->app->bind(\App\Modules\Chat\Rag\VectorRetrieval::class, VectorRetrieval::class);
        $this->app->bind(\App\Modules\Chat\Rag\HybridRetrieval::class, HybridRetrieval::class);

        // RagRetrieverInterface → concrete implementation (DatabaseRetrieval avoids circular dep with HybridRetrieval)
        $this->app->bind(RagRetrieverInterface::class, DatabaseRetrieval::class);

        // Prompt builder — takes RagRetrieverInterface
        $this->app->bind(PromptBuilder::class, function ($app) {
            return new PromptBuilder($app->make(RagRetrieverInterface::class), config('chat.faithfulness_threshold', 0.75));
        });

        // Intent parser
        $this->app->bind(IntentParser::class, function ($app) {
            return new IntentParser();
        });

        // Job profile registry
        $this->app->bind(JobProfileRegistry::class, function () {
            return new JobProfileRegistry();
        });

        // Tool registry (singleton so tools persist across the request)
        $this->app->singleton(ToolRegistry::class, function ($app) {
            $registry = new ToolRegistry();
            $candidatesTool = new CandidatesTool();
            $registry->register('candidates', $candidatesTool, $candidatesTool->definition());
            $screenTool = $app->make(ScreenCandidateTool::class);
            $registry->register('screen_candidate', $screenTool, $screenTool->definition());
            $renderTool = new RenderDynamicUiTool();
            $registry->register('render_dynamic_ui', $renderTool, $renderTool->definition());
            $retrieveTool = new RetrieveContextTool($app->make(PromptBuilder::class));
            $registry->register('retrieve_context', $retrieveTool, $retrieveTool->definition());
            return $registry;
        });

        // Chat Query Service (orchestrator)
        $this->app->bind(ChatQueryService::class, function ($app) {
            return new ChatQueryService(
                llmProvider: $app->make(ChatProviderInterface::class),
                intentParser: $app->make(IntentParser::class),
                promptBuilder: $app->make(PromptBuilder::class),
                retriever: $app->make(RagRetrieverInterface::class),
                history: $app->make(ConversationHistoryService::class),
                toolRegistry: $app->make(ToolRegistry::class),
                profiles: $app->make(JobProfileRegistry::class),
            );
        });

        // Collection indexer
        $this->app->bind(\App\Modules\Chat\Rag\CollectionIndexer::class, function ($app) {
            return new CollectionIndexer(
                $app->make(CollectionRegistryInterface::class),
                $app->make(DocumentChunker::class),
                $app->make(DocumentChunkRepository::class),
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot()
    {
        $this->app->bind('docs', function () {
            return new HybridRetrieval(
                app(CollectionRegistryInterface::class),
                app(DocumentChunker::class),
                app(DocumentChunkRepository::class),
            );
        });

        CollectionRegistry::configure(config('collections'));
    }
}