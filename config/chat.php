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
    | The chat path can expose native LLM tools. When `tools.enabled` is on,
    | the registered tools from the ToolRegistry are sent to the LLM with
    | every request; the LLM may then request a tool call, which the server
    | executes and feeds back for a final answer.
    |
    | A caller may still pass its own `tools` array in the request body,
    | which overrides the server-side set.
    |
    */

    'tools' => [
        'enabled' => filter_var(env('CHAT_TOOLS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_rounds' => (int) env('CHAT_TOOLS_MAX_ROUNDS', 5),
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

];
