<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\ToolInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Parses a free-form job description into the structured requirements matrix
 * consumed by the `candidates` tool.
 *
 * The model calls this when the user supplies a job post (Persian or English)
 * and wants matching candidates. The tool runs a dedicated LLM prompt, parses
 * the JSON reply, and normalises it against the exact `job_requirements`
 * schema (skill, evidence_terms, weight, priority, category, min_experience)
 * so the output feeds `candidates` without any transformation.
 */
class JobAnalysisTool implements ToolInterface
{
    use ToolTrait;

    /**
     * Allowed enum values, kept in sync with CandidatesTool's schema.
     */
    protected const PRIORITIES = ['required', 'important', 'nice_to_have'];

    protected const CATEGORIES = ['technical', 'cultural', 'experience', 'education'];

    public function __construct(
        protected ChatProviderInterface $llmProvider,
    ) {}

    public function name(): string
    {
        return 'job_analysis';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'talent';
    }

    /**
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'job_analysis',
            'description' => 'Analyze a full job description text and extract a structured requirements matrix compatible with the "candidates" tool. Use when the user provides a job description and wants to find matching candidates. Output includes skills, evidence_terms (Persian+English), weights, priorities, categories, and min_experience. Feed the output directly into the candidates tool.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'job_description' => [
                        'type' => 'string',
                        'description' => 'The full job description/post text to analyze (Persian or English).',
                    ],
                    'extract_evidence_terms' => [
                        'type' => 'boolean',
                        'description' => 'When true (default), each requirement also gets distinctive Persian and English evidence terms/aliases used to match stored profiles.',
                        'default' => true,
                    ],
                ],
                'required' => ['job_description'],
            ],
        ];
    }

    /**
     * @param  array{job_description?: string, extract_evidence_terms?: bool}  $arguments
     * @return array<string,mixed>
     */
    public function __invoke(array $arguments): array
    {
        $description = trim((string) ($arguments['job_description'] ?? ''));
        $extractTerms = (bool) ($arguments['extract_evidence_terms']
            ?? config('chat.tools.defaults.job_analysis.extract_evidence_terms', true));

        if ($description === '') {
            return [
                'error' => 'The "job_description" argument is required.',
                'error_code' => 'INVALID_ARGS',
            ];
        }

        try {
            $raw = $this->requestRequirements($description, $extractTerms);
        } catch (Throwable $e) {
            Log::warning('JobAnalysisTool LLM call failed', ['error' => $e->getMessage()]);

            return [
                'error' => 'Job analysis failed.',
                'error_code' => 'ANALYSIS_FAILED',
            ];
        }

        $requirements = $this->normalizeRequirements($this->decodeRequirements($raw));

        if ($requirements === []) {
            return [
                'error' => 'The model did not return a usable requirements matrix.',
                'error_code' => 'PARSE_FAILED',
                'job_requirements' => [],
            ];
        }

        return [
            'job_requirements' => $requirements,
            'requirement_count' => count($requirements),
            'extract_evidence_terms' => $extractTerms,
        ];
    }

    /**
     * Call the LLM and return its raw text content.
     */
    protected function requestRequirements(string $description, bool $extractTerms): string
    {
        $model = (string) config('chat.tools.defaults.job_analysis.model', '');
        $temperature = 0.1;
        $maxTokens = (int) config('chat.tools.defaults.job_analysis.max_tokens', 2000);

        $messages = [
            [
                'role' => 'system',
                'content' => $this->systemPrompt($extractTerms),
            ],
            [
                'role' => 'user',
                'content' => $description,
            ],
        ];

        $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);

        return (string) ($response['choices'][0]['message']['content'] ?? '');
    }

    protected function systemPrompt(bool $extractTerms): string
    {
        $termsLine = $extractTerms
            ? '- "evidence_terms": distinctive Persian AND English terms, aliases, and transliterations used to match the skill in stored profiles (e.g. for React: ["React", "ReactJS", "ری اکت", "ری‌اکتی"])].'
            : '- "evidence_terms": an array with just the canonical skill name.';

        return "You extract job requirements from a job description and return ONLY a JSON object, with no prose, no markdown, no explanation.\n\n"
            ."Schema:\n"
            .'{"job_requirements": [{"skill": string, "evidence_terms": string[], "weight": number 0..1, "priority": one of required|important|nice_to_have, "category": one of technical|cultural|experience|education, "min_experience": number|null}]}'."\n\n"
            ."Rules:\n"
            ."- Extract one entry per distinct requirement (skills, tools, degrees, experience, cultural traits).\n"
            .$termsLine."\n"
            ."- weight: 1.0 = must-have / heavily emphasised, lower = nice-to-have.\n"
            ."- priority: 'required' for explicit must-haves, 'important' for strong preferences, 'nice_to_have' otherwise.\n"
            ."- category: classify each requirement.\n"
            ."- min_experience: total years required if the description states one for this requirement, else null.\n"
            ."- If no requirements are found, return {\"job_requirements\": []}.\n"
            .'Output valid JSON only.';
    }

    /**
     * Pull the JSON object out of the model reply (tolerating code fences).
     */
    protected function decodeRequirements(string $raw): array
    {
        $text = trim($raw);

        if ($text === '') {
            return [];
        }

        // Strip markdown code fences if present.
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            // Fall back to extracting the first {...} block.
            $start = strpos($text, '{');
            $end = strrpos($text, '}');

            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }

        if (! is_array($decoded)) {
            return [];
        }

        // Accept either a bare array or {"job_requirements": [...]}.
        if (isset($decoded['job_requirements']) && is_array($decoded['job_requirements'])) {
            return $decoded['job_requirements'];
        }

        return array_is_list($decoded) ? $decoded : [];
    }

    /**
     * Normalise and validate the requirements against the candidates schema.
     *
     * @param  array<int,mixed>  $requirements
     * @return array<int,array<string,mixed>>
     */
    protected function normalizeRequirements(array $requirements): array
    {
        $normalized = [];

        foreach ($requirements as $requirement) {
            if (! is_array($requirement)) {
                continue;
            }

            $skill = trim((string) ($requirement['skill'] ?? ''));

            if ($skill === '') {
                continue;
            }

            $weight = isset($requirement['weight']) && is_numeric($requirement['weight'])
                ? max(0.0, min(1.0, (float) $requirement['weight']))
                : 0.5;

            $priority = (string) ($requirement['priority'] ?? 'important');
            if (! in_array($priority, self::PRIORITIES, true)) {
                $priority = 'important';
            }

            $category = (string) ($requirement['category'] ?? 'technical');
            if (! in_array($category, self::CATEGORIES, true)) {
                $category = 'technical';
            }

            $entry = [
                'skill' => $skill,
                'evidence_terms' => $this->normalizeTerms($requirement['evidence_terms'] ?? [], $skill),
                'weight' => round($weight, 4),
                'priority' => $priority,
                'category' => $category,
            ];

            $minExperience = $requirement['min_experience'] ?? null;
            if (is_numeric($minExperience)) {
                $entry['min_experience'] = (float) $minExperience;
            }

            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * @return array<int,string>
     */
    protected function normalizeTerms(mixed $terms, string $skill): array
    {
        if (! is_array($terms) || $terms === []) {
            return [$skill];
        }

        $out = [];
        foreach ($terms as $term) {
            if (! is_string($term)) {
                continue;
            }

            $term = trim($term);

            if ($term !== '') {
                $out[] = $term;
            }
        }

        return $out === [] ? [$skill] : array_values(array_unique($out));
    }
}
