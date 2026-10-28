<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\RagRetrieverInterface;

/**
 * Builds RAG-grounded system prompts for chat queries.
 *
 * Mirrors cchat's OpenWebUIProvider two-step retrieval semantics:
 * 1. Retrieve chunks for the collection
 * 2. Validate context confidence (faithfulness threshold)
 * 3. Inject context between "--- Context from Knowledge Base ---" markers
 */
class PromptBuilder
{
    protected RagRetrieverInterface $retriever;
    protected float $faithfulnessThreshold;

    public function __construct(RagRetrieverInterface $retriever)
    {
        $this->retriever = $retriever;
        $this->faithfulnessThreshold = (float) config('chat.faithfulness_threshold', 0.75);
    }

    /**
     * Retrieve context chunks for a query.
     *
     * @param string $collectionName Collection identifier.
     * @param string $query User query.
     * @param int $topK Number of chunks to retrieve.
     * @return array Retrieved chunks.
     */
    public function retrieveContext(string $collectionName, string $query, int $topK): array
    {
        return $this->retriever->retrieve($collectionName, $query, $topK);
    }

    /**
     * Format retrieved chunks into the RAG context block.
     *
     * @param array $chunks Retrieved chunks.
     * @return string Formatted context block, or empty string if no valid context.
     */
    public function formatContext(array $chunks): string
    {
        if (empty($chunks)) {
            return 'No relevant context available from the knowledge base. Use the available tools: candidates, screen_candidate.';
        }

        $textContent = '';
        foreach ($chunks as $chunk) {
            $content = is_array($chunk) ? ($chunk['content'] ?? '') : ($chunk->content ?? '');
            if (! is_string($content) || trim($content) === '') {
                continue;
            }
            $textContent .= "\n---\n" . $content;
        }

        return "--- Context from Knowledge Base ---\n"
            . ($textContent ?: 'No relevant data found.')
            . "\n--- End Context ---\n\n"
            . "Tools available: candidates, screen_candidate. Use 'candidates' with job_requirements to get ranked matches, then use 'screen_candidate' on matched candidates for detailed scoring.\n"
            . "IMPORTANT: You must ground all your answers strictly in the context provided above. Do NOT use external knowledge or make assumptions. If the context does not contain enough information to answer the question, state that the information is not available and do not fabricate a response.\n"
            . "PRIVACY RULE: Candidate personal data (full names, phone numbers, emails, addresses) is NOT available in the data. Never reveal or fabricate candidate names. When asked for candidate names, respond that this information is not available in the data. Use candidate IDs and skills for identification.";
    }

    /**
     * Validate that retrieved chunks meet the faithfulness threshold.
     *
     * @param array $chunks Retrieved chunks.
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

        return !$hasDistance;
    }

    /**
     * Inject RAG context into the message array.
     *
     * Prepends context to the first system message; when no system message
     * exists, prepends it to the first user message.
     *
     * @param array $messages Original messages.
     * @param string $ragContext Formatted context block.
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
            if (($msg['role'] ?? '') === 'system' && !$systemFound) {
                $systemFound = true;
                $enhanced[] = [
                    'role' => 'system',
                    'content' => ($msg['content'] ?? '') . "\n\n" . $ragContext,
                ];
            } else {
                $enhanced[] = $msg;
            }
        }

        if (!$systemFound && !empty($enhanced)) {
            $enhanced[0]['content'] = $ragContext . "\n\n" . ($enhanced[0]['content'] ?? '');
        }

        return $enhanced;
    }
}