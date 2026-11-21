<?php

namespace App\Modules\Chat\Services;

/**
 * Deterministic intent parser shim for JobVision chat queries.
 *
 * Historically this class mirrored cchat's keyword-based intent classification
 * with hardcoded Persian/English patterns. Those patterns were skill/entity
 * matches (e.g. "mechanical engineer", "high pressure") masquerading as intent
 * signals, so they were removed: retrieval (vector search over the relevant
 * corpus) handles skills, and the LLM classifier handles intent.
 *
 * This class is now only the fallback used by LLMClassifier when the LLM is
 * disabled, returns unparseable output, is low-confidence, or returns an
 * unknown intent. In every such case it returns the generic `chat` intent so
 * the chat path still answers via the base persona + RAG grounding over the
 * topic's default collection, without guessing a domain-specific intent from
 * keywords.
 *
 * `classify()` returns an associative array so callers read the intent name
 * from `$result['intent']` and the knowledge collection to ground the answer
 * with from `$result['collection']`.
 *
 * The constructor keeps an optional `?DomainRegistry` argument so existing
 * `new IntentParser` (no-arg) instantiations keep working. The registry and the
 * config-backed collection resolvers are retained for API stability even though
 * `classify()` no longer derives a collection.
 */
class IntentParser
{
    protected ?DomainRegistry $domainRegistry;

    /**
     * @param  DomainRegistry|null  $domainRegistry  Optional registry used to
     *         resolve domain-owned intent collections. When null, collection
     *         resolution falls back to config('chat.classifier.collections').
     */
    public function __construct(?DomainRegistry $domainRegistry = null)
    {
        $this->domainRegistry = $domainRegistry;
    }

    /**
     * Classify the last user message and return routing metadata.
     *
     * The deterministic keyword matcher was removed; this fallback now always
     * returns the generic `chat` intent. Callers that need a collection should
     * use the topic's default collection (handled upstream in
     * ChatQueryService), not an intent-derived one.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @return array{intent: string, collection: ?string, query: ?string}
     */
    public function classify(array $messages): array
    {
        return ['intent' => 'chat', 'collection' => null, 'query' => $this->lastUserContent($messages)];
    }

    /**
     * Resolve the knowledge collection an intent should be grounded with.
     *
     * Precedence:
     *   1. DomainProvider::intentMetadata()[$intent]['collection'] — only
     *      when a DomainRegistry was injected (domain-owned intents).
     *   2. config('chat.classifier.collections')[$intent] — fallback for
     *      intents not owned by a DomainProvider (e.g. job-post intents).
     *   3. null — caller applies the default collection.
     */
    public function resolveCollectionForIntent(string $intent): ?string
    {
        if ($this->domainRegistry !== null) {
            $meta = $this->domainRegistry->allIntentMetadata()[$intent] ?? null;
            if (is_array($meta) && isset($meta['collection']) && is_string($meta['collection']) && $meta['collection'] !== '') {
                return $meta['collection'];
            }
        }

        $mapped = config('chat.classifier.collections', []);
        if (is_array($mapped) && isset($mapped[$intent]) && is_string($mapped[$intent]) && $mapped[$intent] !== '') {
            return $mapped[$intent];
        }

        return null;
    }

    /**
     * Resolve the collection a chat turn should be grounded with.
     *
     * Precedence: an explicit collection from the caller (e.g. the UI topic
     * picker) wins, then the intent-derived collection, then the configured
     * default. The intent mapping is what lets a question about a candidate
     * reach the `candidates` corpus instead of always hitting job posts.
     *
     * @param  array<int,array<string,mixed>>  $messages
     */
    public function resolveCollection(array $messages, ?string $explicit = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }

        $intent = $this->classify($messages);

        return $intent['collection']
            ?? (string) config('chat.rag.auto_context_collection', 'jobvision-chat');
    }

    /**
     * Return the content of the last user message, or null when none exists.
     *
     * @param  array<int,array<string,mixed>>  $messages
     */
    protected function lastUserContent(array $messages): ?string
    {
        $lastUserMsg = $this->getLastUserMessage($messages);

        if (! $lastUserMsg) {
            return null;
        }

        return (string) ($lastUserMsg['content'] ?? '');
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user');

        if (empty($userMessages)) {
            return null;
        }

        return end($userMessages);
    }
}