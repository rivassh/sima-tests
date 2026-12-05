<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Asynchronous learning-event payload.
 *
 * Dispatched from the chat tool loop after a turn completes. The payload
 * contains ZERO PII, secrets, tokens, names, phone numbers, emails, or
 * unrestricted user text — only sanitized, provider-neutral metadata:
 *   - trace_id
 *   - conversation_id (non-sensitive identifier)
 *   - turn_index
 *   - selected tool name
 *   - tool read/write classification
 *   - model/provider name
 *   - prompt/completion token counts when supplied
 *   - provider latency
 *   - tool execution latency
 *   - validation outcome
 *   - fallback reason category
 *   - final status
 */
class LearningEvent implements ShouldQueue
{
    use SerializesModels;

    public int $timeout = 30;

    public function __construct(
        public readonly string $traceId,
        public readonly string $spanId,
        public readonly ?int $conversationId,
        public readonly int $turnIndex,
        public readonly ?string $toolName,
        public readonly ?string $toolClassification,
        public readonly ?string $modelName,
        public readonly ?string $providerName,
        public readonly ?int $promptTokens,
        public readonly ?int $completionTokens,
        public readonly ?float $providerLatencyMs,
        public readonly ?float $toolLatencyMs,
        public readonly ?string $validationOutcome,
        public readonly ?string $fallbackReasonCategory,
        public readonly string $finalStatus
    ) {
    }

    public function handle(): void
    {
        // No-op by default. Observability consumers can listen to this
        // job's payload and forward it to their backend of choice.
    }
}
