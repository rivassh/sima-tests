<?php

namespace App\Modules\Chat\Adapters;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Tools\InfrastructureException;
use Illuminate\Support\Facades\Log;

/**
 * Decorator that wraps a primary provider and falls back to a secondary
 * provider ONLY for infrastructure failures.
 *
 * Infrastructure failures are:
 *   - HTTP 5xx
 *   - connection failure
 *   - network timeout
 *   - provider transport failure
 *
 * Fallback is NEVER triggered for:
 *   - schema validation failures
 *   - malformed tool calls
 *   - unknown tools
 *   - authorization failures
 *   - application/domain exceptions
 *   - invalid model content
 *
 * The decorator preserves the primary provider's request/response shape
 * and never claims a live provider was tested unless it was actually
 * reachable.
 */
class FallbackChatProvider implements ChatProviderInterface
{
    public function __construct(
        protected ChatProviderInterface $primary,
        protected ChatProviderInterface $fallback,
        protected bool $enabled = true
    ) {
    }

    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?array $tools = null, ?string $responseFormat = null): array
    {
        try {
            return $this->primary->complete($messages, $model, $temperature, $maxTokens, $tools, $responseFormat);
        } catch (InfrastructureException $e) {
            return $this->handleFallback($e, function () use ($messages, $model, $temperature, $maxTokens, $tools, $responseFormat) {
                return $this->fallback->complete($messages, "", $temperature, $maxTokens, $tools, $responseFormat);
            });
        }
    }

    public function completeWithTools(array $messages, array $tools, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?string $toolChoice = null, ?string $responseFormat = null): array
    {
        try {
            return $this->primary->completeWithTools($messages, $tools, $model, $temperature, $maxTokens, $toolChoice, $responseFormat);
        } catch (InfrastructureException $e) {
            return $this->handleFallback($e, function () use ($messages, $tools, $model, $temperature, $maxTokens, $toolChoice, $responseFormat) {
                return $this->fallback->completeWithTools($messages, $tools, "", $temperature, $maxTokens, $toolChoice, $responseFormat);
            });
        }
    }

    /**
     * Whether fallback is currently enabled.
     */
    public function isFallbackEnabled(): bool
    {
        return $this->enabled && config('chat.fallback.enabled', true);
    }

    /**
     * @param callable $fallbackCall
     */
    protected function handleFallback(InfrastructureException $e, callable $fallbackCall): array
    {
        if (! $this->isFallbackEnabled()) {
            throw $e;
        }

        Log::warning('Primary provider failed; falling back to secondary provider', [
            'error' => $e->getMessage(),
            'error_type' => get_class($e),
            'fallback_reason_category' => 'infrastructure',
        ]);

        try {
            return $fallbackCall();
        } catch (InfrastructureException $fallbackError) {
            Log::warning('Fallback provider also failed', [
                'error' => $fallbackError->getMessage(),
                'error_type' => get_class($fallbackError),
                'fallback_reason_category' => 'infrastructure',
            ]);

            throw $fallbackError;
        }
    }
}
