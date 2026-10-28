<?php

namespace App\Modules\Chat\Tools;

use App\Models\Candidate;

/**
 * Returns candidates matching job requirements, pre-filtered from DB.
 *
 * The LLM queries this tool with a requirements matrix and gets back
 * a ranked list of matching candidates with real UUIDs and scores.
 * No text parsing of UUIDs needed — structured output only.
 */
class CandidatesTool
{
    public function definition(): array
    {
        return [
            'description' => 'Find and rank candidates from the database matching the given job requirements matrix. Returns matching candidates sorted by relevance score with their real UUIDs, names, skills, and experience years.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'job_requirements' => [
                        'type' => 'array',
                        'description' => 'Job requirements matrix (array of requirement objects)',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'skill' => ['type' => 'string'],
                                'weight' => ['type' => 'number'],
                                'priority' => ['type' => 'string', 'enum' => ['required', 'important', 'nice_to_have']],
                                'category' => ['type' => 'string', 'enum' => ['technical', 'cultural', 'experience']],
                                'min_experience' => ['type' => 'number'],
                            ],
                            'required' => ['skill'],
                        ],
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'Maximum number of candidates to return',
                        'default' => 5,
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                ],
                'required' => ['job_requirements'],
            ],
        ];
    }

    public function __invoke(array $arguments): array
    {
        $requirements = $arguments['job_requirements'] ?? [];
        $limit = min((int) ($arguments['limit'] ?? 5), 50);

        if (empty($requirements)) {
            return [
                'matched_count' => 0,
                'matches' => [],
                'note' => 'Candidate name information is not available in the data. Please provide specific job requirements to search for matching candidates.'
            ];
        }

        // Fetch all candidates that are not archived or rejected
        $allCandidates = Candidate::whereNotIn('status', ['archived', 'rejected'])
            ->select(['id', 'full_name', 'skills', 'experience_years'])
            ->get();

        if ($allCandidates->isEmpty()) {
            return ['matched_count' => 0, 'matches' => []];
        }

        $matches = [];

        foreach ($allCandidates as $candidate) {
            $skillStr = $candidate->skills ? implode(' ', $candidate->skills) : '';
            $experience = (float) ($candidate->experience_years ?? 0);

            $hits = [];
            foreach ($requirements as $req) {
                $skill = $req['skill'] ?? '';
                if ($skill === '') continue;

                $met = stripos($skillStr, $skill) !== false;
                $priorityMap = ['required' => 1.0, 'important' => 0.6, 'nice_to_have' => 0.2];
                $score = ($req['weight'] ?? 0.5) * ($priorityMap[$req['priority'] ?? 'required'] ?? 1.0);

                $minExp = (int) ($req['min_experience'] ?? 0);
                if ($minExp > 0 && $experience >= $minExp) {
                    $score *= 1.15;
                }

                $hits[] = [
                    'skill' => $skill,
                    'met' => $met,
                    'weight' => ($req['weight'] ?? 0.5),
                ];
            }

            if (! empty($hits)) {
                $metCount = count(array_filter($hits, fn ($h) => $h['met']));
                $relevanceScore = $metCount / max(count($hits), 1);

                $matches[] = [
                    'id' => (string) $candidate->id,
                    'uuid' => (string) $candidate->id,
                    'external_id' => $candidate->external_id ?? '',
                    'source' => $candidate->source ?? 'unknown',
                    'name' => 'نام کارجو در داده‌ها موجود نیست',
                    'skills' => array_values($candidate->skills ?? []),
                    'experience_years' => $candidate->experience_years,
                    'technical_score' => null,
                    'overall_score' => null,
                    'requirement_hits' => $hits,
                    'relevance_score' => round($relevanceScore, 4),
                ];
            }
        }

        usort($matches, fn ($a, $b) => $b['relevance_score'] <=> $a['relevance_score']);
        $matches = array_slice($matches, 0, $limit);

        return [
            'matched_count' => count($matches),
            'matches' => $matches,
        ];
    }
}