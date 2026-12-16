<?php

namespace App\Providers;

use App\Modules\Chat\Adapters\FallbackChatProvider;
use App\Modules\Chat\Adapters\MimoAdapterChatProvider;
use App\Modules\Chat\Adapters\OllamaChatProvider;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Contracts\EmbeddingProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Domains\Talent\TalentDomainProvider;
use App\Modules\Chat\Rag\CollectionRegistry;
use App\Modules\Chat\Rag\DatabaseRetrieval;
use App\Modules\Chat\Rag\DocumentChunker;
use App\Modules\Chat\Rag\HybridRetrieval;
use App\Modules\Chat\Rag\VectorRetrieval;
use App\Modules\Chat\Repositories\DatabaseConversationRepository;
use App\Modules\Chat\Repositories\DocumentChunkRepository;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Services\ChatObservability;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\CollectionIndexer;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Services\DomainRegistry;
use App\Modules\Chat\Services\Embedding\HashingEmbeddingProvider;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\JobProfileRegistry;
use App\Modules\Chat\Services\LLMClassifier;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Services\ToolSanitizer;
use App\Modules\Chat\Services\TopicAwareGuardrailManager;
use App\Modules\Chat\Services\TopicRegistry;
use App\Modules\Chat\Tools\CityLookupTool;
use App\Modules\Chat\Tools\FinalAnswerTool;
use App\Modules\Chat\Tools\HybridSearchTool;
use App\Modules\Chat\Tools\MissingTool;
use App\Modules\Chat\Tools\RenderDynamicUiTool;
use App\Modules\Chat\Tools\RetrieveContextTool;
use App\Modules\Chat\Tools\SearchNetTool;
use App\Modules\Chat\Tools\SortByTool;
use App\Modules\Chat\Tools\ToolRegistry;
use App\Modules\Chat\Tools\ToolSchemaValidator;
use App\Modules\Chat\Tools\VectorSearchTool;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;

class ChatServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register()
    {
        // LLM Provider — primary Mimo adapter, wrapped with an infrastructure
        // fallback to the local Ollama provider (HTTP 5xx, connection failure,
        // network timeout, transport failure only).
        $this->app->bind(ChatProviderInterface::class, function ($app) {
            $primary = new MimoAdapterChatProvider(
                baseUrl: config('llm.base_url', env('LLM_BASE_URL', 'http://localhost:8000')),
                apiKey: config('llm.api_key', env('LLM_API_KEY', '')),
            );

            $fallback = new OllamaChatProvider(
                baseUrl: config('chat.fallback.ollama.base_url', config('services.ollama.base_url', 'http://localhost:11434')),
                apiKey: config('chat.fallback.ollama.api_key', config('services.ollama.api_key', '')),
                model: config('chat.fallback.ollama.model', 'llama3.1:8b'),
                timeout: (int) config('chat.fallback.ollama.timeout', 120),
                connectTimeout: (int) config('chat.fallback.ollama.connect_timeout', 10),
            );

            return new FallbackChatProvider(
                primary: $primary,
                fallback: $fallback,
                enabled: (bool) config('chat.fallback.enabled', true)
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
        $this->app->bind(DatabaseRetrieval::class, DatabaseRetrieval::class);
        $this->app->bind(DocumentChunker::class, DocumentChunker::class);
        $this->app->bind(VectorRetrieval::class, VectorRetrieval::class);
        $this->app->bind(HybridRetrieval::class, function ($app) {
            return new HybridRetrieval(
                $app->make(DatabaseRetrieval::class),
                $app->make(VectorRetrieval::class)
            );
        });

        // RagRetrieverInterface → HybridRetrieval (combines keyword + vector search)
        $this->app->bind(RagRetrieverInterface::class, HybridRetrieval::class);

        // Intent parser — optional DomainRegistry enables domain-owned intent
        // collections; without it, collections fall back to config.
        $this->app->bind(IntentParser::class, function ($app) {
            return new IntentParser($app->make(DomainRegistry::class));
        });

        // Prompt repository — database-stored prompt templates with a short
        // cache TTL so a DB outage degrades gracefully.
        $this->app->bind(PromptRepository::class, function ($app) {
            return new PromptRepository((int) config('chat.prompts.cache_ttl', 300));
        });

        // Domain Registry (singleton, registered once at boot)
        $this->app->singleton(DomainRegistry::class, function ($app) {
            return new DomainRegistry;
        });

        // Talent Domain Provider - registered in DomainRegistry
        $this->app->singleton(TalentDomainProvider::class, function ($app) {
            return new TalentDomainProvider;
        });

        // Register domain providers and their tools
        $this->app->booted(function ($app) {
            $domainRegistry = $app->make(DomainRegistry::class);
            $toolRegistry = $app->make(ToolRegistry::class);

            // Register Talent domain provider
            $talentProvider = $app->make(TalentDomainProvider::class);
            $domainRegistry->register($talentProvider->domain(), $talentProvider);
            $talentProvider->registerTools($toolRegistry);

            // Future domain providers would be registered here similarly
        });

        // LLM intent classifier — low-temperature JSON classification with
        // deterministic fallback. Uses DomainRegistry for dynamic intent list,
        // config for job-intent collections, and ToolRegistry for available
        // tool names in the system prompt.
        $this->app->bind(LLMClassifier::class, function ($app) {
            return new LLMClassifier(
                $app->make(ChatProviderInterface::class),
                $app->make(PromptRepository::class),
                $app->make(IntentParser::class),
                $app->make(DomainRegistry::class),
                $app->make(ToolRegistry::class),
            );
        });

        // Prompt builder — takes RagRetrieverInterface and PromptRepository
        $this->app->bind(PromptBuilder::class, function ($app) {
            return new PromptBuilder(
                $app->make(RagRetrieverInterface::class),
                $app->make(PromptRepository::class)
            );
        });
        // Job profile registry
        $this->app->bind(JobProfileRegistry::class, function () {
            return new JobProfileRegistry;
        });

        // Tool registry (singleton so tools persist across the request).
        // Tools are registered via DomainProvider::registerTools() at boot time.
        // General/search tools are registered here directly.
        $this->app->singleton(ToolRegistry::class, function ($app) {
            $registry = new ToolRegistry($app->make(Repository::class));

            // General/UI tools
            $renderTool = new RenderDynamicUiTool;
            $registry->registerTool($renderTool);
            $retrieveTool = new RetrieveContextTool($app->make(PromptBuilder::class));
            $registry->registerTool($retrieveTool);

            // Public/general tools — always allowed for every topic.
            // `final_answer` is the terminal answer tool; model must call it
            // to produce the final structured response.
            $registry->registerTool(new FinalAnswerTool);

            // General/search tools (TASK-202, TASK-203, TASK-204, TASK-205)
            $registry->registerTool(new SearchNetTool($app->make(ChatProviderInterface::class)));
            $registry->registerTool(new CityLookupTool);
            $registry->registerTool(new SortByTool);
            $registry->registerTool(new MissingTool);

            // Search tools — semantic (pgvector) and hybrid (keyword + vector with RRF fusion)
            $registry->registerTool(new VectorSearchTool(
                $app->make(VectorRetrieval::class),
                $app->make(CollectionRegistryInterface::class),
            ));
            $registry->registerTool(new HybridSearchTool(
                $app->make(HybridRetrieval::class),
                $app->make(CollectionRegistryInterface::class),
            ));

            // Talent tools (candidates, screen_candidate, job_analysis) are registered
            // via TalentDomainProvider::registerTools() in the booted callback above.
            // Do NOT register them here to avoid double registration.

            return $registry;
        });

        // ToolSchemaValidator — strict JSON-Schema validation for tool args.
        $this->app->bind(ToolSchemaValidator::class, function ($app) {
            return new ToolSchemaValidator;
        });

        // ChatObservability — provider-neutral structured metrics.
        $this->app->bind(ChatObservability::class, function ($app) {
            return new ChatObservability;
        });

        // ToolSanitizer — sanitizes tool results before sending them to the model.
        $this->app->bind(ToolSanitizer::class, function ($app) {
            return new ToolSanitizer($app->make(TopicAwareGuardrailManager::class));
        });

        // TopicAwareGuardrailManager — merges global + topic guardrails.
        $this->app->singleton(TopicAwareGuardrailManager::class, function ($app) {
            return new TopicAwareGuardrailManager(
                $app->make(GuardrailSettingsManager::class),
                $app->make(TopicRegistry::class)
            );
        });

        // Chat Query Service (orchestrator)
        $this->app->bind(ChatQueryService::class, function ($app) {
            return new ChatQueryService(
                llmProvider: $app->make(ChatProviderInterface::class),
                intentParser: $app->make(IntentParser::class),
                llmClassifier: $app->make(LLMClassifier::class),
                promptBuilder: $app->make(PromptBuilder::class),
                retriever: $app->make(RagRetrieverInterface::class),
                history: $app->make(ConversationHistoryService::class),
                toolRegistry: $app->make(ToolRegistry::class),
                topicRegistry: $app->make(TopicRegistry::class),
                domainRegistry: $app->make(DomainRegistry::class),
                observability: $app->make(ChatObservability::class),
                sanitizer: $app->make(ToolSanitizer::class),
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
        CollectionRegistry::loadDbOverrides();
    }
}
