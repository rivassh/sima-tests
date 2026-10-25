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

        // Seed the collection registry from config/collections.php.
        CollectionRegistry::configure(config('collections', []));

        // Overlay any runtime additions from the `collections` DB table
        // (allows adding a domain via DB, not just config).
        CollectionRegistry::loadDbOverrides();

        $this->app->bind(CollectionRegistryInterface::class, CollectionRegistry::class);

        // Embedding provider: a deterministic local encoder keeps the web
        // container inside the 1.5 GB budget (no transformer is loaded).
        $this->app->bind(EmbeddingProviderInterface::class, function () {
            return new HashingEmbeddingProvider(
                dimensions: (int) config('chat.embedding.dimensions', 384)
            );
        });

        $this->app->bind(VectorRetrieval::class, function ($app) {
            return new VectorRetrieval($app->make(EmbeddingProviderInterface::class));
        });

        $this->app->bind(DocumentChunker::class, function () {
            return new DocumentChunker(
                chunkSize: (int) config('chat.embedding.chunk_size', 900),
                overlap: (int) config('chat.embedding.chunk_overlap', 150)
            );
        });

        $this->app->bind(DocumentChunkRepository::class, function ($app) {
            return new DocumentChunkRepository(
                embedder: $app->make(EmbeddingProviderInterface::class),
                vector: $app->make(VectorRetrieval::class)
            );
        });

        $this->app->bind(CollectionIndexer::class, function ($app) {
            return new CollectionIndexer(
                registry: $app->make(CollectionRegistryInterface::class),
                chunker: $app->make(DocumentChunker::class),
                chunks: $app->make(DocumentChunkRepository::class)
            );
        });

        // RAG retriever: keyword search (ILIKE) fused with vector search (pgvector).
        $this->app->bind(RagRetrieverInterface::class, function ($app) {
            return new HybridRetrieval(
                keyword: $app->make(DatabaseRetrieval::class),
                vector: $app->make(VectorRetrieval::class)
            );
        });

        // Bind conversation history storage
        $this->app->bind(ConversationRepositoryInterface::class, DatabaseConversationRepository::class);

        // Bind intent parser
        $this->app->bind(IntentParser::class, function () {
            return new IntentParser();
        });

        // Bind prompt builder
        $this->app->bind(PromptBuilder::class, function ($app) {
            return new PromptBuilder($app->make(RagRetrieverInterface::class));
        });

        // Bind conversation history service
        $this->app->bind(ConversationHistoryService::class, function ($app) {
            return new ConversationHistoryService($app->make(ConversationRepositoryInterface::class));
        });

        // Bind ChatQueryService (orchestrator)
        $this->app->bind(ChatQueryService::class, function ($app) {
            return new ChatQueryService(
                llmProvider: $app->make(ChatProviderInterface::class),
                intentParser: $app->make(IntentParser::class),
                promptBuilder: $app->make(PromptBuilder::class),
                retriever: $app->make(RagRetrieverInterface::class),
                history: $app->make(ConversationHistoryService::class),
                toolRegistry: $app->make(\App\Modules\Chat\Tools\ToolRegistry::class),
            );
        });

// Bind the tool registry with the available chat tools.
        $this->app->bind(\App\Modules\Chat\Tools\ToolRegistry::class, function ($app) {
            $registry = new \App\Modules\Chat\Tools\ToolRegistry();

            $renderUi = new \App\Modules\Chat\Tools\RenderDynamicUiTool();
            $registry->register('render_dynamic_ui', $renderUi, $renderUi->definition());

            $screenTool = new \App\Modules\Chat\Tools\ScreenCandidateTool(
                $app->make(\App\Services\AI\Contracts\LLMClientInterface::class),
                $app->make(\App\Services\Talent\CandidateSourceFactory::class)
            );
            $registry->register('screen_candidate', $screenTool, $screenTool->definition());

            $candidatesTool = new \App\Modules\Chat\Tools\CandidatesTool();
            $registry->register('candidates', $candidatesTool, $candidatesTool->definition());

            return $registry;
        });
    }

    public function boot(): void
    {
        // Routes are registered in routes/ui/api.php (inside the v1 API group),
        // consistent with the rest of the application.
        $this->loadMigrationsFrom(__DIR__ . '/../Modules/Chat/database/migrations');

        $this->commands([
            \App\Modules\Chat\Console\Commands\ChatEvaluationCommand::class,
            \App\Modules\Chat\Console\Commands\ChatIndexCommand::class,
        ]);
    }
}
