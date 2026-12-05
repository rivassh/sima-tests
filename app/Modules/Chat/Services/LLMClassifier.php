<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Tools\ToolRegistry;

/**
 * LLM-based intent classifier for chat queries.
 *
 * Issues a separate low-temperature completion against the
 * `classifier.intent` prompt template and parses a strict JSON response.
 * On any failure (provider error, unparseable JSON, low confidence) it falls
 * back to the deterministic IntentParser so chat never hard-fails.
 *
 * The list of known intents, the intent -> collection mapping, and the
 * suggested tool names are all sourced dynamically from DomainRegistry,
 * config('chat.classifier.collections'), and the ToolRegistry. Adding a new
 * DomainProvider (or a new job intent in config) requires no change here and
 * leaks no cross-topic data into the system prompt.
 */
class LLMClassifier
{
    protected ChatProviderInterface $provider;

    protected PromptRepository $prompts;

    protected IntentParser $intentParser;

    protected DomainRegistry $domainRegistry;

    protected ?ToolRegistry $toolRegistry;

    protected array $config;

    public function __construct(
        ChatProviderInterface $provider,
        PromptRepository $prompts,
        IntentParser $intentParser,
        DomainRegistry $domainRegistry,
        ?ToolRegistry $toolRegistry = null
    ) {
        $this->provider = $provider;
        $this->prompts = $prompts;
        $this->intentParser = $intentParser;
        $this->domainRegistry = $domainRegistry;
        $this->toolRegistry = $toolRegistry;
        $this->config = [
            'enabled' => (bool) config('chat.classifier.enabled', true),
            'model' => config('chat.classifier.model', 'youse'),
            'confidence_threshold' => (float) config('chat.classifier.confidence_threshold', 0.7),
            'fallback_to_deterministic' => (bool) config('chat.classifier.fallback_to_deterministic', true),
            // Intent -> collection fallback map for intents NOT owned by a
            // DomainProvider (e.g. job-post intents). Domain-owned intents
            // resolve their collection from intentMetadata()['collection'].
            'collections' => (array) config('chat.classifier.collections', []),
        ];
    }

    /**
     * Classify the conversation and return routing metadata compatible with
     * IntentParser::classify(), plus classifier-specific fields.
     *
     * @return array{intent:string, collection:?string, query:?string, confidence:float, reasoning:string, suggested_tools:array, extracted_params:array}
     */
    public function classify(array $messages): array
    {
        if (! $this->config['enabled']) {
            return $this->intentParser->classify($messages);
        }

        try {
            $variables = $this->buildClassifierVariables();
            $dbPrompt = $this->prompts->getClassifierPrompt();
            $systemContent = $dbPrompt?->content ?? $this->buildDefaultClassifierPrompt($variables);
            // Render whichever prompt source is used (DB template or default)
            // with the current intent/collection/tool set so the prompt always
            // reflects the live registry without a code change.
            $systemContent = $this->prompts->renderTemplate($systemContent, $variables);
            $lastUser = $this->lastUserMessage($messages);

            // Read temperature and response_format from prompt config (DB)
            $promptConfig = $dbPrompt?->config ?? [];
            $temperature = $promptConfig['temperature'] ?? 0.1;
            $responseFormat = $promptConfig['response_format'] ?? null;

            $response = $this->provider->complete(
                [
                    ['role' => 'system', 'content' => $systemContent],
                    ['role' => 'user', 'content' => $this->buildClassifierInput($lastUser, $messages)],
                ],
                $this->config['model'],
                $temperature,
                null,
                null,
                $responseFormat
            );

            $text = (string) (($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
            $data = json_decode($text, true);
            if (! is_array($data) || ! isset($data['intent']) || ! is_string($data['intent'])) {
                return $this->intentParser->classify($messages);
            }

            $confidence = max(0.0, min(1.0, (float) ($data['confidence'] ?? 0.0)));

            if ($confidence < $this->config['confidence_threshold'] && $this->config['fallback_to_deterministic']) {
                return $this->intentParser->classify($messages);
            }

            // If classifier returns an intent not in DomainRegistry, fall back to general chat
            $intent = $data['intent'];
            if (! $this->domainRegistry->hasIntent($intent)) {
                return $this->intentParser->classify($messages);
            }

            return [
                'intent' => $intent,
                'collection' => $this->resolveCollectionForIntent($intent),
                'query' => $lastUser,
                'confidence' => $confidence,
                'reasoning' => is_string($data['reasoning'] ?? null) ? $data['reasoning'] : '',
                'suggested_tools' => is_array($data['suggested_tools'] ?? null) ? $data['suggested_tools'] : [],
                'extracted_params' => is_array($data['extracted_params'] ?? null) ? $data['extracted_params'] : [],
            ];
        } catch (\Throwable $e) {
            if ($this->config['fallback_to_deterministic']) {
                return $this->intentParser->classify($messages);
            }

            throw $e;
        }
    }

    /**
     * Resolve the knowledge collection an intent should be grounded with.
     *
     * Precedence:
     *   1. DomainProvider::intentMetadata()[$intent]['collection'] — the
     *      authoritative mapping for domain-owned intents.
     *   2. config('chat.classifier.collections')[$intent] — fallback for
     *      intents not owned by a DomainProvider (e.g. job-post intents).
     *   3. null — the caller falls back to the default collection.
     */
    public function resolveCollectionForIntent(string $intent): ?string
    {
        $meta = $this->domainRegistry->allIntentMetadata()[$intent] ?? null;
        if (is_array($meta) && isset($meta['collection']) && is_string($meta['collection']) && $meta['collection'] !== '') {
            return $meta['collection'];
        }

        $mapped = $this->config['collections'][$intent] ?? null;
        if (is_string($mapped) && $mapped !== '') {
            return $mapped;
        }

        return null;
    }

    /**
     * Build the template variables rendered into the classifier system prompt.
     *
     * - available_intents: pipe-separated intent names (JSON enum value)
     * - available_collections: comma-separated distinct collection names
     * - available_tools: comma-separated registered tool names
     *
     * @return array<string, string>
     */
    protected function buildClassifierVariables(): array
    {
        $intentNames = $this->domainRegistry->intentNames();
        $configIntents = array_keys($this->config['collections']);
        $allIntents = array_values(array_unique(array_merge($intentNames, $configIntents, ['chat'])));

        $metadata = $this->domainRegistry->allIntentMetadata();
        $collections = [];
        foreach ($allIntents as $intent) {
            $meta = $metadata[$intent] ?? [];
            $collection = is_array($meta) ? ($meta['collection'] ?? null) : null;
            if (! is_string($collection) || $collection === '') {
                $collection = $this->config['collections'][$intent] ?? null;
            }
            if (is_string($collection) && $collection !== '') {
                $collections[$collection] = true;
            }
        }

        $tools = $this->toolRegistry?->names() ?? [];

        return [
            'available_intents' => implode('|', $allIntents),
            'available_collections' => implode(', ', array_keys($collections)),
            'available_tools' => implode(', ', $tools),
        ];
    }

    /**
     * Build the default classifier prompt (used when no DB row exists).
     *
     * The intent enum, per-intent descriptions, and suggested tools are all
     * derived from the registry/config so the prompt is fully generic.
     *
     * @param  array<string, string>  $variables  Pre-built template variables.
     */
    protected function buildDefaultClassifierPrompt(array $variables): string
    {
        $intentList = $variables['available_intents'];
        $availableTools = $variables['available_tools'];

        $metadata = $this->domainRegistry->allIntentMetadata();
        $descriptions = [];
        foreach ($metadata as $intent => $meta) {
            $descriptions[] = "- {$intent}: {$meta['description']}";
        }
        $descriptionText = $descriptions === [] ? '' : implode("\n", $descriptions)."\n";

        $toolsLine = $availableTools === '' ? '' : "\nAvailable tools: {$availableTools}";

        return <<<JSON
You are an intent classifier for JobVision's ســـیــمـا assistant.
Analyze the user's message. Return ONLY a JSON object:
{"intent":"{$intentList}","confidence":0.0-1.0,"reasoning":"brief","suggested_tools":[],"extracted_params":{"skills":[],"location":null,"experience_level":null,"job_title":null}}
Known intents:
{$descriptionText}chat=general conversation. Persian-first.{$toolsLine}
JSON;
    }

    protected function buildClassifierInput(string $lastUser, array $messages): string
    {
        $history = array_values(array_filter($messages, fn ($m) => (($m['role'] ?? '') === 'user' || ($m['role'] ?? '') === 'assistant')));
        $history = array_slice($history, -6);

        $lines = [];
        foreach ($history as $msg) {
            $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $lines[] = ucfirst($role).': '.(string) ($msg['content'] ?? '');
        }

        $lines[] = 'User: '.$lastUser;

        return trim("Classify the latest user message given this conversation history:\n\n".implode("\n", $lines));
    }

    protected function lastUserMessage(array $messages): ?string
    {
        $userMessages = array_values(array_filter($messages, fn ($m) => (($m['role'] ?? '') === 'user')));
        if ($userMessages === []) {
            return '';
        }

        return (string) (end($userMessages)['content'] ?? '');
    }
}