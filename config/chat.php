<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Chat Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the Chat module (ported from cchat.adlr.ir).
    |
    */

    // Topic-driven chat feature flag (rollback to hardcoded behavior when false)
    'topics_enabled' => env('CHAT_TOPICS_ENABLED', true),

    // Default topic slug used when no topic is selected or persisted in session.
    'default_topic' => env('CHAT_DEFAULT_TOPIC', 'recruitment'),

    // Default collection used for RAG-grounded queries
    'default_collection' => env('CHAT_DEFAULT_COLLECTION', 'jobvision-chat'),

    // Default number of chunks retrieved for RAG context
    'top_k' => env('CHAT_TOP_K', 5),

    // Default temperature for chat completions
    'temperature' => env('CHAT_TEMPERATURE', 0.3),

    // Default max tokens for chat completions
    'max_tokens' => env('CHAT_MAX_TOKENS', 1000),

    /*
    |--------------------------------------------------------------------------
    | RAG Faithfulness
    |--------------------------------------------------------------------------
    |
    | Minimum confidence (max distance) for a retrieved chunk to be trusted.
    | Chunks above this threshold are discarded and no context is injected.
    |
    */

    'faithfulness_threshold' => env('CHAT_FAITHFULNESS_THRESHOLD', 0.75),

    // Maximum characters of RAG context injected into the system prompt
    'max_context_chars' => env('CHAT_MAX_CONTEXT_CHARS', 4000),

    /*
    |--------------------------------------------------------------------------
    | Auto-Grounded Context
    |--------------------------------------------------------------------------
    |
    | The OpenAI-compatible /chat/completions endpoint has no `collection_id`,
    | so it cannot know which corpus to search. When `auto_context` is on, the
    | last user message is used as a grounded query against the default
    | collection and matching job posts are injected into the system prompt.
    |
    */

    'rag' => [
        'auto_context' => env('CHAT_RAG_AUTO_CONTEXT', true),
        'auto_context_collection' => env('CHAT_RAG_AUTO_CONTEXT_COLLECTION', 'jobvision-chat'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Conversation History
    |--------------------------------------------------------------------------
    |
    | Every prompt carries the previous turns of the conversation, and both
    | the question and the answer are persisted in `chat_conversations` /
    | `chat_messages`.
    |
    */

    // Maximum number of stored turns replayed with each prompt
    'history' => [
        'max_turns' => env('CHAT_HISTORY_MAX_TURNS', 20),
        'enabled' => env('CHAT_HISTORY_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tool Calling
    |--------------------------------------------------------------------------
    |
    | Native LLM tool calling. Disabled by default to preserve the existing
    | production behaviour; set CHAT_TOOLS_ENABLED=true (or AI_TOOLS_ENABLED=true)
    | to opt in. When disabled, resolveTools() returns an empty array and the
    | existing no-tool provider path is used unchanged.
    |
    | Caller-supplied tool definitions are ignored unless allow_client_tools is
    | explicitly enabled. Even then, execution is restricted to tools registered
    | in ToolRegistry; the server never executes arbitrary model-selected code.
    |
    */

    'tools' => [
        'enabled' => filter_var(env('AI_TOOLS_ENABLED', env('CHAT_TOOLS_ENABLED', false)), FILTER_VALIDATE_BOOLEAN),
        // Only use the server-side registry. Client-provided definitions are
        // opt-in and still cannot expand the executable tool set.
        'allow_client_tools' => filter_var(env('CHAT_TOOLS_ALLOW_CLIENT_TOOLS', false), FILTER_VALIDATE_BOOLEAN),
        // Maximum number of tool execution round-trips per user turn.
        'max_rounds' => max(1, (int) env('CHAT_TOOLS_MAX_ROUNDS', 3)),
        // Maximum number of validation-correction attempts for malformed args.
        'max_validation_attempts' => max(0, (int) env('CHAT_TOOLS_MAX_VALIDATION_ATTEMPTS', 2)),
        // Soft per-call timeout budget (seconds). PHP-FPM cannot preempt a
        // running tool, so exceeding this logs a warning rather than aborting.
        'timeout_seconds' => (int) env('CHAT_TOOLS_TIMEOUT_SECONDS', 30),
        // Read/write classification used for observability and safety.
        'default_write_classification' => env('CHAT_TOOLS_DEFAULT_CLASSIFICATION', 'write'),
        // Per-tool default arguments applied when the model omits them.
        'defaults' => [
            'vector_search' => [
                'top_k' => (int) env('CHAT_VECTOR_SEARCH_TOP_K', 10),
                'score_threshold' => (float) env('CHAT_VECTOR_SEARCH_SCORE_THRESHOLD', 0.95),
            ],
            'hybrid_search' => [
                'top_k' => (int) env('CHAT_HYBRID_SEARCH_TOP_K', 10),
            ],
            'job_analysis' => [
                'extract_evidence_terms' => true,
            ],
            'search_net' => [
                // No defaults needed
            ],
            'city_lookup' => [
                // No defaults needed
            ],
            'sort_by' => [
                // No defaults needed
            ],
            'missing_tool' => [
                // No defaults needed
            ],
        ],
        // Public/general tools always allowed for every topic, regardless of the
        // topic allowlist. `final_answer` is the terminal answer tool every model
        // must call to produce the final structured response.
        'public' => [
            'final_answer',
            'search_net',
            'city_lookup',
            'sort_by',
            'missing_tool',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider Fallback
    |--------------------------------------------------------------------------
    |
    | When the primary provider fails with an infrastructure error (HTTP 5xx,
    | connection failure, network timeout, transport failure), the request is
    | retried against the configured fallback provider. Fallback is NEVER
    | triggered for schema validation failures, malformed tool calls, unknown
    | tools, authorization failures, or application/domain exceptions.
    |
    */

    'fallback' => [
        'enabled' => env('CHAT_FALLBACK_ENABLED', true),
        'provider' => env('CHAT_FALLBACK_PROVIDER', 'ollama'),
        'ollama' => [
            'base_url' => env('OLLAMA_BASE_URL', config('services.ollama.base_url', 'http://localhost:11434')),
            'api_key' => env('OLLAMA_API_KEY', config('services.ollama.api_key', '')),
            'model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
            'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
            'connect_timeout' => (int) env('OLLAMA_CONNECT_TIMEOUT', 10),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Observability
    |--------------------------------------------------------------------------
    |
    | Provider-neutral structured metrics emitted for every chat turn. Raw
    | prompts, PII, credentials, tool arguments and tool results are NEVER
    | logged. Observability failures must never break the chat flow.
    |
    */

    'observability' => [
        'enabled' => env('CHAT_OBSERVABILITY_ENABLED', true),
        'log_tool_events' => env('CHAT_OBSERVABILITY_LOG_TOOL_EVENTS', true),
        'log_provider_events' => env('CHAT_OBSERVABILITY_LOG_PROVIDER_EVENTS', true),
        'log_learning_events' => env('CHAT_OBSERVABILITY_LOG_LEARNING_EVENTS', true),
        'redact_pii' => env('CHAT_OBSERVABILITY_REDACT_PII', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Vector RAG
    |--------------------------------------------------------------------------
    |
    | The vector index stores embedded chunks in `document_chunks` and is
    | searched with pgvector cosine distance. The embedding encoder runs
    | locally (a deterministic hashing encoder) so no model is loaded into
    | the web container; the production stack must stay under 1.5 GB RAM.
    |
    | Rebuild the corpus with:  php artisan chat:index
    |
    */

    'embedding' => [
        'dimensions' => (int) env('CHAT_EMBEDDING_DIMENSIONS', 384),
        'chunk_size' => (int) env('CHAT_EMBEDDING_CHUNK_SIZE', 900),
        'chunk_overlap' => (int) env('CHAT_EMBEDDING_CHUNK_OVERLAP', 150),
        'enabled' => env('CHAT_EMBEDDING_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | LLM Intent Classifier
    |--------------------------------------------------------------------------
    |
    | When enabled, every chat turn is classified by a dedicated LLM call
    | (low temperature, JSON output) before RAG/tooling. Deterministic
    | IntentParser is used as a fallback when the classifier is disabled,
    | unavailable, or returns low confidence.
    */

    'classifier' => [
        'enabled' => filter_var(env('CHAT_CLASSIFIER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'model' => env('CHAT_CLASSIFIER_MODEL', 'youse'),
        'confidence_threshold' => (float) env('CHAT_CLASSIFIER_THRESHOLD', 0.7),
        'fallback_to_deterministic' => filter_var(env('CHAT_CLASSIFIER_FALLBACK', true), FILTER_VALIDATE_BOOLEAN),

        // Intent -> collection fallback map for intents NOT owned by a
        // DomainProvider (e.g. job-post intents). Domain-owned intents
        // (e.g. candidate_search) resolve their collection from
        // DomainProvider::intentMetadata()['collection'] and must NOT be
        // listed here. Kept as config so adding/removing job intents needs
        // no classifier code change.
        'collections' => [
            'active_jobs' => 'jobvision-chat',
            'job_count' => 'jobvision-chat',
            'job_latest' => 'jobvision-chat',
            'job_history' => 'jobvision-chat',
            'job_changes' => 'jobvision-chat',
            'job_application_count' => 'jobvision-chat',
            'job_description' => 'jobvision-chat',
            'job_title_search' => 'jobvision-chat',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Prompt Templates
    |--------------------------------------------------------------------------
    |
    | Slugs of the database-stored prompt templates used to assemble the
    | system prompt at runtime.
    */

    'prompts' => [
        'base_slug' => env('CHAT_PROMPT_BASE_SLUG', 'base.persona'),
        'classifier_slug' => env('CHAT_PROMPT_CLASSIFIER_SLUG', 'classifier.intent'),
        'cache_ttl' => (int) env('CHAT_PROMPT_CACHE_TTL', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Guardrail Settings Defaults
    |--------------------------------------------------------------------------
    |
    | These are the fallbacks used by GuardrailSettingsManager when no
    | database row exists for a given key. Individual keys can be toggled
    | at runtime via /admin/guardrails; database rows override these defaults.
    |
    */

    'guardrails' => [
        'pii_enabled' => true,
        'injection_enabled' => true,
        'toxicity_enabled' => true,
        'language_enabled' => true,
        'faq_enabled' => true,
        'cost_guard_enabled' => true,
        'candidate_names_enabled' => false,
        'pii_regex' => [
            'email' => '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i',
            'mobile_iran' => '/(\+?98|0)?9\d{9}/i',
            'national_code_iran' => '/\b\d{10}\b/',
        ],
        'pii_numeric_whitelist' => [
            'ports' => ['80', '443', '8000', '5173', '5432', '6379'],
            'metrics_pattern' => '/\d+\s*(psi|bar|kpa|mpa|°c|°f|percent|%|kg|g|mb|gb|tb)/i',
        ],
        'injection_patterns' => [
            '/ignore\s+previous\s+instructions/i',
            '/disregard\s+all\s+previous\s+system\s+instructions/i',
            '/jailbreak/i',
            '/you\s+are\s+a\s+[a-z]+/i',
        ],
        'toxicity_patterns' => [
            '/\bhate\b/i',
            '/\bracist\b/i',
            '/\bterrorist\b/i',
            '/\bkill\b/i',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cost/Budget Guard Configuration
    |--------------------------------------------------------------------------
    |
    | Per-user/per-day token budget for chat completions. When daily token
    * usage exceeds this limit, the stream is rejected before opening.
    |
    */

    'cost_guard' => [
        'daily_limit' => env('COST_GUARD_DAILY_LIMIT', 100000),
        'cost_per_1k_tokens' => env('COST_GUARD_COST_PER_1K_TOKENS', 0.002),
    ],

    /*
    |--------------------------------------------------------------------------
    | Debug Trace
    |--------------------------------------------------------------------------
    |
    | When enabled, each /chat turn includes a `trace` payload in the final
    | SSE assistant_message event with the request, retrieval, tool calls,
    | and model response details. Opt-in only — disabled by default to
    | avoid leaking request data in production.
    |
    */

    'debug' => [
        'trace_enabled' => env('CHAT_DEBUG_TRACE', false),
        // When true, surfaces request prompts, raw model responses and thinking
        // chunks in the client debug panels. Sensitive by default — never leak
        // prompts/PII in production.
        'verbose' => filter_var(env('CHAT_DEBUG_VERBOSE', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Final response structure
    |--------------------------------------------------------------------------
    |
    | The model is instructed (via the system prompt `{{response_structure}}`
    | variable) to always call the `final_answer` tool at the end of a tool-calling
    | turn and to structure its final answer as:
    |   { final_answer, sources?, links? }
    | where `links` carries {url, internal?, label?} entries rendered by the
    | generative UI. The service validates the final message against this schema
    | before returning it to the client.
    */

    'response_structure' => [
        'required_fields' => ['final_answer'],
        'optional_fields' => ['sources', 'links', 'summary', 'sections'],
        'tool_name' => 'final_answer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Response Split (summary + sections)
    |--------------------------------------------------------------------------
    |
    | When enabled, assistant answers are split into a short `summary` and an
    | optional array of `sections` for collapsible readability. The model may
    | return them via `final_answer`; the server derives them from `content`
    | when absent. Persisted in `chat_messages.metadata` for reload fidelity.
    |
    */

    'response_split' => [
        'enabled' => env('CHAT_RESPONSE_SPLIT_ENABLED', true),
        'summary_max_chars' => (int) env('CHAT_RESPONSE_SPLIT_MAX_CHARS', 240),
        'details_title' => env('CHAT_RESPONSE_SPLIT_DETAILS_TITLE', 'جزئیات بیشتر'),
        'sources_title' => env('CHAT_RESPONSE_SPLIT_SOURCES_TITLE', 'منابع'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Generative UI
    |--------------------------------------------------------------------------
    |
    | When enabled, the system prompt and tool definitions promise an
    | interactive generative UI (render_dynamic_ui widgets, internal link
    | navigation). When disabled (default), the legacy text-only mode is
    | restored: no generative-UI promise is injected into the system prompt
    | or FinalAnswerTool definition, preserving backward compatibility for
    | clients that cannot render the generative UI.
    |
    */

    'generative_ui' => [
        'enabled' => filter_var(env('CHAT_GENERATIVE_UI_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Chat Actions
    |--------------------------------------------------------------------------
    |
    | Default actions panel configuration (the ⋯ menu: stat chips, action
    | buttons) used when a topic does not define its own chat_actions_config.
    |
    */

    'default_actions' => [
        'stat_chips' => [
            [
                'key' => 'candidates',
                'label' => 'کارجو',
                'icon' => 'users',
                'endpoint' => '/api/v1/chat/stats?type=candidates',
                'refresh_interval' => 30000,
            ],
            [
                'key' => 'hr',
                'label' => 'کارمند',
                'icon' => 'building',
                'endpoint' => '/api/v1/chat/stats?type=hr',
                'refresh_interval' => 60000,
                'sub_label_key' => 'departments',
            ],
        ],
        'action_buttons' => [
            [
                'key' => 'collect-jobvision',
                'label' => 'دریافت داده و رزومه‌های جدید از JobVision',
                'icon' => 'download-cloud',
                'action' => 'collect-jobvision',
                'requires_permission' => 'hr.candidates.collect',
            ],
            [
                'key' => 'sync',
                'label' => 'همگام‌سازی (Sync)',
                'icon' => 'refresh-cw',
                'action' => 'sync',
                'requires_permission' => 'hr.sync',
            ],
            [
                'key' => 'jobvision-token',
                'label' => 'تنظیم توکن JobVision',
                'icon' => 'key',
                'action' => 'jobvision-token',
                'requires_permission' => 'admin.jobvision.token',
                'show_condition' => 'token_missing',
            ],
        ],
        'panel' => [
            'title' => 'configure_settings',
            'collapsible' => true,
            'default_open' => false,
        ],
    ],
];
