<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Repositories\PromptRepository;
use Illuminate\Support\Facades\Log;

/**
 * Builds RAG-grounded system prompts for chat queries.
 *
 * Mirrors cchat's OpenWebUIProvider two-step retrieval semantics:
 * 1. Retrieve chunks for the collection
 * 2. Validate context confidence (faithfulness threshold)
 * 3. Inject context between "--- Context from Knowledge Base ---" markers
 *
 * Additionally assembles the full system prompt from database-stored base
 * and topic prompt templates, rendered with runtime variables.
 */
class PromptBuilder
{
    protected RagRetrieverInterface $retriever;

    protected PromptRepository $prompts;

    protected GuardrailSettingsManager $guardrails;

    protected float $faithfulnessThreshold;

    public function __construct(RagRetrieverInterface $retriever, ?PromptRepository $prompts = null, ?GuardrailSettingsManager $guardrails = null)
    {
        $this->retriever = $retriever;
        $this->prompts = $prompts ?? app(PromptRepository::class);
        $this->guardrails = $guardrails ?? app(GuardrailSettingsManager::class);
        $this->faithfulnessThreshold = (float) config('chat.faithfulness_threshold', 0.75);
    }

    /**
     * Detect the user's language from the last user message.
     *
     * Returns 'Persian' when the text contains Persian characters, 'English'
     * when it contains Latin letters, and falls back to 'Persian' for mixed or
     * unknown text so the default behaviour stays Persian-first.
     *
     * @param  array<string, mixed>  $messages  Message array to scan.
     * @return string 'Persian'|'English'
     */
    public function detectUserLanguage(array $messages): string
    {
        $text = '';
        foreach (array_reverse($messages) as $message) {
            if (isset($message['role'], $message['content'])
                && $message['role'] === 'user'
                && is_string($message['content'])
                && trim($message['content']) !== '') {
                $text = $message['content'];
                break;
            }
        }

        if ($text === '') {
            return 'Persian';
        }

        $hasPersian = preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text) === 1;
        $hasEnglish = preg_match('/[a-zA-Z]/', $text) === 1;

        if ($hasEnglish && ! $hasPersian) {
            return 'English';
        }

        return 'Persian';
    }

    /**
     * Retrieve context chunks for a query.
     *
     * @param  string  $collectionName  Collection identifier.
     * @param  string  $query  User query.
     * @param  int  $topK  Number of chunks to retrieve.
     * @return array Retrieved chunks.
     */
    public function retrieveContext(string $collectionName, string $query, int $topK): array
    {
        return $this->retriever->retrieve($collectionName, $query, $topK);
    }

    /**
     * Format retrieved chunks into the RAG context block.
     *
     * @param  array  $chunks  Retrieved chunks.
     * @param  string|null  $intent  Detected conversation intent, when known.
     * @return string Formatted context block, or empty string if no valid context.
     */
    public function formatContext(array $chunks, ?string $intent = null): string
    {
        if (empty($chunks)) {
            return "No relevant context available from the knowledge base.\n"
                ."IMPORTANT: Do NOT use external knowledge or make assumptions. If the knowledge base does not contain enough information to answer, state that the information is not available and do not fabricate a response.\n"
                .$this->candidateNamePrivacyRule($intent);
        }

        $textContent = '';
        foreach ($chunks as $chunk) {
            $content = is_array($chunk) ? ($chunk['content'] ?? '') : ($chunk->content ?? '');
            if (! is_string($content) || trim($content) === '') {
                continue;
            }
            $textContent .= "\n---\n".$content;
        }

        return "--- Context from Knowledge Base ---\n"
            .($textContent ?: 'No relevant data found.')
            ."\n--- End Context ---\n\n"
            ."IMPORTANT: You must ground all your answers strictly in the context provided above. Do NOT use external knowledge or make assumptions. If the context does not contain enough information to answer the question, state that the information is not available and do not fabricate a response.\n"
            .$this->candidateNamePrivacyRule($intent);
    }

    /**
     * Return the candidate-name privacy rule when the guardrail is enabled.
     * When candidate names are allowed (guardrail disabled, or the detected
     * intent is explicitly allowlisted), no restriction is added.
     */
    protected function candidateNamePrivacyRule(?string $intent = null): string
    {
        if ($this->guardrails->isEnabled('candidate_names_enabled', $intent)) {
            return '';
        }

        return 'PRIVACY RULE: Candidate personal data (full names, phone numbers, emails, addresses) is NOT available in the data. Never reveal or fabricate candidate names. When asked for candidate names, respond that this information is not available in the data. Use candidate IDs and skills for identification.';
    }

    /**
     * Validate that retrieved chunks meet the faithfulness threshold.
     *
     * @param  array  $chunks  Retrieved chunks.
     * @return bool True when context is trustworthy.
     */
    public function validateContextConfidence(array $chunks): bool
    {
        if (empty($chunks)) {
            return false;
        }

        $hasDistance = false;
        foreach ($chunks as $chunk) {
            $distance = is_array($chunk) ? ($chunk['distance'] ?? null) : ($chunk->distance ?? null);
            if (is_numeric($distance)) {
                $hasDistance = true;
                if ((float) $distance <= $this->faithfulnessThreshold) {
                    return true;
                }
            }
        }

        return ! $hasDistance;
    }

    /**
     * Inject RAG context into the message array.
     *
     * Prepends context to the first system message; when no system message
     * exists, prepends it to the first user message.
     *
     * @param  array  $messages  Original messages.
     * @param  string  $ragContext  Formatted context block.
     * @return array Enhanced messages.
     */
    public function injectContext(array $messages, string $ragContext): array
    {
        if ($ragContext === '') {
            return $messages;
        }

        $enhanced = [];
        $systemFound = false;

        foreach ($messages as $msg) {
            if (($msg['role'] ?? '') === 'system' && ! $systemFound) {
                $systemFound = true;
                $enhanced[] = [
                    'role' => 'system',
                    'content' => ($msg['content'] ?? '')."\n\n".$ragContext,
                ];
            } else {
                $enhanced[] = $msg;
            }
        }

        if (! $systemFound && ! empty($enhanced)) {
            $enhanced[0]['content'] = $ragContext."\n\n".($enhanced[0]['content'] ?? '');
        }

        return $enhanced;
    }

    /**
     * Assemble the full system prompt from the active base persona template
     * and the topic-specific template for the detected intent, rendered with
     * runtime variables.
     *
     * When $includeTopicPrompt is false the intent-specific topic fragment is
     * omitted and only the base persona is used. Callers set this to prevent
     * cross-topic leakage: e.g. a company-profile turn must not receive the
     * job-statistics instructions just because the classifier guessed a job
     * intent.
     *
     * @param  array<string, mixed>  $variables  Template values keyed by placeholder name (e.g. {{current_date}})
     */
    public function buildSystemPrompt(string $intent, array $variables = [], bool $includeTopicPrompt = true): string
    {
        $merged = array_merge([
            'current_date' => now()->toDateString(),
            'user_language' => $this->detectUserLanguage($variables),
            'conversation_summary' => '',
            'available_tools' => '',
        ], $variables);

        $parts = [];

        try {
            $base = $this->prompts->getActiveBasePrompt();
            if ($base !== null) {
                $parts[] = $this->renderTemplate($base->content, $merged);
            }

            if ($includeTopicPrompt) {
                $topic = $this->prompts->getActiveTopicPrompt($intent);
                if ($topic !== null) {
                    $parts[] = $this->renderTemplate($topic->content, $merged);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to assemble system prompt from database', [
                'intent' => $intent,
                'error' => $e->getMessage(),
            ]);
        }

        // Configurable language enforcement, gated by the `language_enabled`
        // guardrail (admin-toggleable at /admin/guardrails). Emitted as a
        // dedicated fragment so the response language can be controlled from
        // settings without editing the stored base/topic prompt templates.
        // This also guarantees a system prompt exists even when no base
        // template is active, preventing an unintended English fallback.
        if ($this->guardrails->isEnabled('language_enabled')) {
            $parts[] = $this->buildLanguageDirective((string) ($merged['user_language'] ?? 'Persian'));
        }

        if ($parts === []) {
            return '';
        }

        return implode("\n\n---\n\n", $parts);
    }

    /**
     * Build the response-language directive fragment for the system prompt.
     *
     * The directive is intentionally explicit ("never switch to English") so a
     * Persian-first user does not receive an English answer when the model
     * would otherwise default to English. Controlled by the `language_enabled`
     * guardrail so it can be disabled from /admin/guardrails.
     */
    protected function buildLanguageDirective(string $language): string
    {
        if ($language === 'English') {
            return 'Language directive: The user is writing in English. Respond in English only. Do not switch to Persian unless the user does.';
        }

        return 'Language directive: The user is writing in Persian. Respond ENTIRELY in Persian (فارسی). Never switch to English and do not mix scripts.';
    }

    /**
     * Render `{{variable}}` placeholders in a template. Only scalar values
     * are interpolated so DB-stored templates cannot execute arbitrary code.
     */
    public function renderTemplate(string $content, array $variables): string
    {
        foreach ($variables as $key => $value) {
            if (! is_string($key) || $key === '' || strpbrk($key, '{} ') !== false || str_contains($key, "\n")) {
                continue;
            }
            if (! is_string($value) && ! is_int($value) && ! is_float($value) && ! is_bool($value)) {
                continue;
            }
            $content = str_replace('{{'.$key.'}}', (string) $value, $content);
        }

        return $content;
    }
}
