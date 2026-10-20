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

];
