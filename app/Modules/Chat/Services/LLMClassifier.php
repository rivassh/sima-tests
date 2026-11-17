<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Repositories\PromptRepository;

/**
 * LLM-based intent classifier for chat queries.
 *
 * Issues a separate low-temperature completion against the
 * `classifier.intent` prompt template and parses a strict JSON response.
 * On any failure (provider error, unparseable JSON, low confidence) it falls
 * back to the deterministic IntentParser so chat never hard-fails.
 */
class LLMClassifier
{
    protected const DEFAULT_CLASSIFIER_PROMPT = <<<'JSON'
You are an intent classifier for JobVision's ســـیــمـا assistant.
Analyze the user's message. Return ONLY a JSON object:
{"intent":"candidate_search|job_count|job_description|active_jobs|job_title_search|job_history|job_changes|job_application_count|chat","confidence":0.0-1.0,"reasoning":"brief","suggested_tools":[],"extracted_params":{"skills":[],"location":null,"experience_level":null,"job_title":null}}
Rules: candidate_search=finding/recruiting candidates; job_count=job statistics; job_description=job post details; active_jobs=open positions; job_title_search=search by title; job_history/job_changes=history/diffs; job_application_count=applicant count; chat=general conversation. Persian-first.
JSON;

    protected ChatProviderInterface $provider;

    protected PromptRepository $prompts;

    protected IntentParser $intentParser;

    protected array $config;

    protected array $intentCollections = [
        'candidate_search' => 'candidates',
        'active_jobs' => 'jobvision-chat',
        'job_count' => 'jobvision-chat',
        'job_latest' => 'jobvision-chat',
        'job_history' => 'jobvision-chat',
        'job_changes' => 'jobvision-chat',
        'job_application_count' => 'jobvision-chat',
        'job_description' => 'jobvision-chat',
        'job_title_search' => 'jobvision-chat',
    ];

    public function __construct(
        ChatProviderInterface $provider,
        PromptRepository $prompts,
        IntentParser $intentParser
    ) {
        $this->provider = $provider;
        $this->prompts = $prompts;
        $this->intentParser = $intentParser;
        $this->config = [
            'enabled' => (bool) config('chat.classifier.enabled', true),
            'model' => config('chat.classifier.model', 'youse'),
            'confidence_threshold' => (float) config('chat.classifier.confidence_threshold', 0.7),
            'fallback_to_deterministic' => (bool) config('chat.classifier.fallback_to_deterministic', true),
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
            $prompt = $this->prompts->getClassifierPrompt();
            $systemContent = $prompt?->content ?? self::DEFAULT_CLASSIFIER_PROMPT;
            $lastUser = $this->lastUserMessage($messages);

            $response = $this->provider->complete(
                [
                    ['role' => 'system', 'content' => $systemContent],
                    ['role' => 'user', 'content' => $this->buildClassifierInput($lastUser, $messages)],
                ],
                $this->config['model'],
                0.1,
                null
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

            return [
                'intent' => $data['intent'],
                'collection' => $this->intentCollections[$data['intent']] ?? null,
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
