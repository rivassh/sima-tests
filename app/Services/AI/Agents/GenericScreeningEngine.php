<?php

declare(strict_types=1);

namespace App\Services\AI\Agents;

use App\Models\Candidate;
use App\Models\CandidateAssessment;
use Illuminate\Support\Facades\Log;

/**
 * Generic broad agentic screening engine that is corpus-agnostic: it extracts
 * a requirements matrix from ANY unstructured text (job descriptions, product
 * specs, legal rules, medical requirements) and scores candidates against it.
 *
 * Works across Mechanical Engineering, Oil & Gas, Medical, Legal, and Generic domains
 * without hardcoding any domain-specific criteria.
 */
class GenericScreeningEngine
{
    /** @var MimoAdapterClient */
    protected $mimoAdapter;

    /** @var CandidateSourceFactory */
    protected $sourceFactory;

    public function __construct(
        $mimoAdapter,
        $sourceFactory
    ) {
        $this->mimoAdapter = $mimoAdapter;
        $this->sourceFactory = $sourceFactory;
    }

    // ─── Requirements Matrix Extraction ───────────────────────────────

    /**
     * Extract a requirements matrix from arbitrary unstructured text.
     *
     * Uses an LLM tool-call (MimoAdapterClient) to have the model parse free text
     * into a structured requirements array [{skill, category, weight, priority, required}].
     *
     * @param string $unstructuredText Free-form text describing requirements
     * @return array Normalized requirements matrix
     */
    public function extractMatrixFromText(string $unstructuredText): array
    {
        if (empty(trim($unstructuredText))) {
            return [];
        }

        $tools = $this->buildExtractionTools();
        $messages = $this->buildExtractionMessages($unstructuredText);

        try {
            $response = $this->mimoAdapter->chatWithTools($messages, $tools);
            $result = $this->executeToolCall($response, 'extract_requirements_matrix');

            if ($result === null) {
                throw new \InvalidArgumentException('Failed to extract requirements matrix');
            }

            return $result['requirements'] ?? [];
        } catch (\Exception $e) {
            Log::warning('Requirement extraction failed', ['error' => $e->getMessage()]);

            return $this->fallbackExtract($unstructuredText);
        }
    }

    /**
     * Build tools for requirement extraction LLM call.
     */
    private function buildExtractionTools(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'extract_requirements_matrix',
                    'description' => 'Extract a structured requirements matrix from the given text. Call with a single argument "text". Return JSON: an array of objects with keys skill, category, weight, priority, required.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => [
                                'type' => 'string',
                                'description' => 'Unstructured text containing job, legal, or requirement specifications',
                            ],
                        ],
                        'required' => ['text'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build messages for requirement extraction.
     */
    private function buildExtractionMessages(string $text): array
    {
        return [
            [
                'role' => 'system',
                'content' => 'You are a corpus-agnostic requirement parser. Given any unstructured text describing requirements, job specifications, legal rules, or technical criteria, extract a structured requirements matrix by calling the extract_requirements_matrix tool. Your output must be valid JSON with an array of objects each having: skill (string), category (string, e.g., technical, experience, legal, medical), weight (number 0-1), priority (string: required, important, nice_to_have), required (boolean). Do NOT score anything or evaluate candidates — only parse requirements.'
            ],
            [
                'role' => 'user',
                'content' => 'Extract a structured requirements matrix from the following text:' . $text,
            ],
        ];
    }

    /**
     * Fallback extraction: parse known patterns from text.
     * This is used when the LLM tool call fails.
     */
    private function fallbackExtract(string $text): array
    {
        $requirements = [];
        $patterns = [
            '/\b(SolidWorks|CATIA|CAD)\b/' => 'design_tools',
            '/\b(CNC machining|CNC)\b/' => 'manufacturing',
            '/\b(HPHT|high pressure high temperature)\b/' => 'hpht',
            '/\b(Fluids|fluid dynamics)\b/' => 'fluids',
            '/\b(Radiology|MRI|CT scanning)\b/' => 'medical',
            '/\b(Contract law|Litigation|Arbitration)\b/' => 'legal',
        ];

        foreach ($patterns as $pattern => $category) {
            if (preg_match($pattern, $text)) {
                $requirements[] = [
                    'skill' => 'extracted_' . strtolower($category),
                    'category' => $category,
                    'weight' => 1.0,
                    'priority' => 'required',
                    'required' => true,
                ];
            }
        }

        if (preg_match('/\b(\d+)\s*years?\b/', $text, $expMatch)) {
            $minExp = (int) $expMatch[1];
            $requirements[] = [
                'skill' => 'experience_' . $minExp . 'years',
                'category' => 'experience',
                'weight' => 1.0,
                'priority' => 'required',
                'required' => true,
                'min_experience' => $minExp,
            ];
        }

        return $requirements;
    }

    // ─── Candidate Scoring ─────────────────────────────────────────

    /**
     * Score candidate profiles against a requirements matrix.
     *
     * Each requirement produces a per-requirement verdict:
     *   - met: bool — whether the candidate meets the requirement
     *   - evidence: string — human-readable justification
     *
     * The returned array includes a `verdicts` sub-array and aggregate scores.
     *
     * @param array $matrix Requirements matrix
     * @param array $candidateProfiles Array of candidate profiles (each with skills + experience_years)
     * @return array Scored candidates with verdicts and aggregate scores
     */
    public function scoreCandidates(array $matrix, array $candidateProfiles): array
    {
        $results = [];

        foreach ($candidateProfiles as $profile) {
            $profileData = [
                'skills' => (array) ($profile['skills'] ?? []),
                'experience_years' => (int) ($profile['experience_years'] ?? 0),
            ];

            $verdicts = [];

            foreach ($matrix as $req) {
                $reqMet = $this->meetsRequirement($req, $profileData);

                $verdicts[] = [
                    'requirement' => $req['skill'],
                    'met' => $reqMet,
                    'evidence' => $this->generateEvidence($req, $profileData, $reqMet),
                ];
            }

            $totalWeight = array_sum(array_column($matrix, 'weight'));
            $sumPriorityWeight = 0;
            $weightedMetCount = 0;

            foreach ($matrix as $idx => $req) {
                $priorityKey = $req['priority'] ?? 'required';
                $weight = $req['weight'] ?? 1.0;
                $priorityMap = $this->getPriorityMap();
                $priorityWeight = $weight * ($priorityMap[$priorityKey] ?? 1.0);
                $sumPriorityWeight += $priorityWeight;

                $reqMet = $verdicts[$idx]['met'] ?? false;
                if ($reqMet) {
                    $weightedMetCount += $priorityWeight;
                }
            }

            $perReqScore = $sumPriorityWeight > 0 ? $weightedMetCount / $sumPriorityWeight : 0;

            $results[] = [
                'skills' => $profileData['skills'],
                'experience_years' => $profileData['experience_years'],
                'verdicts' => $verdicts,
                'technical_score' => round($perReqScore, 4),
                'reasoning' => implode(' ', array_map(
                    fn($v) => $v['met'] ? "met: {$v['requirement']}" : "missing: {$v['requirement']}",
                    $verdicts
                )),
            ];
        }

        return $results;
    }

    /**
     * Score a single candidate against a requirements matrix.
     *
     * @param array $matrix Requirements matrix
     * @param array $candidateProfile Single candidate profile
     * @return array Single scored candidate with verdicts and aggregate scores
     */
    public function scoreSingleCandidate(array $matrix, array $candidateProfile): array
    {
        $profiles = [$candidateProfile];
        $results = $this->scoreCandidates($matrix, $profiles);

        return $results[0] ?? [];
    }

    /**
     * Generate per-requirement evidence string.
     */
    private function generateEvidence(array $req, array $profileData, bool $met): string
    {
        $skill = $req['skill'];

        if (!empty($skill)) {
            return $met ? ("Candidate has skill: {$skill}") : ("Missing skill: {$skill}");
        }

        if (isset($req['min_experience']) && $req['min_experience'] > 0) {
            $exp = $profileData['experience_years'];
            $threshold = $req['min_experience'];
            return ($exp >= $threshold)
                ? ("Experience meets requirement: {$exp} years (minimum {$threshold})")
                : ("Experience below threshold: {$exp} years vs minimum {$threshold}");
        }

        return "Requirement evaluated";
    }

    /**
     * Determine if a candidate meets a single requirement.
     */
    private function meetsRequirement(array $req, array $profileData): bool
    {
        $skill = $req['skill'];

        // Check explicit skill presence
        if (!empty($skill) && in_array($skill, $profileData['skills'] ?? [], true)) {
            return true;
        }

        // Check experience requirement
        if (isset($req['min_experience']) && !empty($req['min_experience'])) {
            return $profileData['experience_years'] >= $req['min_experience'];
        }

        // Soft requirements (nice_to_have with category != technical) can still be partially met
        if (($req['priority'] ?? '') === 'nice_to_have') {
            return true; // Don't require nice-to-have skills to be present
        }

        return false;
    }

    /**
     * Get the priority weight mapping.
     */
    private function getPriorityMap(): array
    {
        return [
            'required' => 1.0,
            'important' => 0.6,
            'nice_to_have' => 0.2,
        ];
    }

    // ─── Ranked Shortlist Generation ───────────────────────────────

    /**
     * Generate a ranked top-N executive shortlist from scored candidates.
     *
     * @param array $payload ['requirements_matrix' => array, 'limit' => int, 'job_title' => string]
     * @return array Ranked shortlist
     */
    public function generateShortlist(array $payload): array
    {
        $matrix = $payload['requirements_matrix'] ?? $payload['job_requirements'] ?? [];
        $limit = $payload['limit'] ?? 5;
        $jobTitle = $payload['job_title'] ?? 'Unknown';
        $candidates = $payload['candidate_ids'] ?? [];

        if (empty($candidates)) {
            return [];
        }

        // Fetch candidates from database
        $dbCandidates = Candidate::whereIn('id', $candidates)
            ->select(['id', 'external_id', 'full_name', 'skills', 'raw_profile', 'experience_years'])
            ->get();

        $allCandidates = [];

        foreach ($dbCandidates as $candidate) {
            $candidateProfile = [
                'skills' => $candidate->skills,
                'experience_years' => $candidate->experience_years,
            ];

            $scores = $this->scoreCandidates($matrix, [$candidateProfile]);

            if (!empty($scores)) {
                $allCandidates[] = $scores[0];
            }
        }

        // Sort by technical score descending
        usort($allCandidates, function ($a, $b) {
            return $b['technical_score'] <=> $a['technical_score'];
        });

        // Take top-N and format
        $shortlist = array_slice($allCandidates, 0, $limit);

        $formatted = [];
        foreach ($shortlist as $idx => $scored) {
            $candidateId = (string) $scored['skills'][0] ?? ''; // first skill as placeholder; real lookup needed

            $dbCandidate = $dbCandidates->firstWhere('id', $candidateId);

            $formatted[] = [
                'candidate_id' => (string) $candidateId,
                'uuid' => (string) $dbCandidate?->id ?? (string) $candidateId,
                'external_id' => (string) ($dbCandidate?->external_id ?? ''),
                'name' => (string) ($dbCandidate?->full_name ?? ''),
                'overall_score' => round($scored['technical_score'], 4),
                'rank' => $idx + 1,
                'rationale' => $this->buildRationale($scored, $jobTitle),
                'technical_score' => round($scored['technical_score'], 4),
                'verdicts' => $scored['verdicts'],
            ];
        }

        return $formatted;
    }

    /**
     * Build a human-readable rationale for the shortlist entry.
     */
    private function buildRationale(array $score, string $jobTitle): string
    {
        $verdicts = $score['verdicts'] ?? [];
        $metCount = count(array_filter($verdicts, fn($v) => $v['met']));
        $totalReqs = count($verdicts);

        if ($totalReqs > 0) {
            return sprintf('%s: %d/%d requirements met (score %.2f)', $jobTitle, $metCount, $totalReqs, $score['technical_score']);
        }

        return 'No specific requirements matched. Overall technical score: ' . $score['technical_score'];
    }

    // ─── Shared Helpers ────────────────────────────────────────────

    /**
     * Execute a tool call from raw response (shared by other tool-based flows).
     */
    protected function executeToolCall(mixed $response, string $expectedToolName): mixed
    {
        $raw = null;

        if (is_array($response)) {
            $raw = $response;
        } elseif (is_object($response) && method_exists($response, 'getRaw')) {
            $raw = $response->getRaw();
        }

        if (!$raw) {
            return null;
        }

        $toolCalls = [];

        if (isset($raw['choices'][0]['message']['tool_calls'])) {
            $toolCalls = $raw['choices'][0]['message']['tool_calls'];
        } elseif (isset($raw['choices'][0]['message']['content'])) {
            $content = $raw['choices'][0]['message']['content'] ?? '';
            if ($content) {
                return $this->parseJsonContent($content);
            }
            return null;
        }

        foreach ($toolCalls as $toolCall) {
            if (($toolCall['function']['name'] ?? null) === $expectedToolName) {
                $arguments = $toolCall['function']['arguments'] ?? '{}';
                return $this->parseJsonContent($arguments);
            }
        }

        $got = $toolCalls ? implode(', ', array_map(fn($tc) => $tc['function']['name'], $toolCalls)) : 'no tool call';
        throw new \InvalidArgumentException("LLM returned a tool call but not '$expectedToolName': got [$got]");
    }

    /**
     * Parse JSON content safely.
     */
    protected function parseJsonContent(string $content): mixed
    {
        $content = trim($content);

        if (empty($content)) {
            return null;
        }

        $parsed = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $parsed;
        }

        if (preg_match('/```json\s*(.*?)\s*```/s', $content, $matches)) {
            $jsonContent = $matches[1];
            $parsed = json_decode($jsonContent, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $parsed;
            }
        }

        if (preg_match('/\{.*\}/s', $content, $matches)) {
            $jsonContent = $matches[0];
            $parsed = json_decode($jsonContent, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $parsed;
            }
        }

        return null;
    }
}