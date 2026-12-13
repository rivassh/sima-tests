<?php

namespace App\Modules\Chat\Tools;

use App\Models\Candidate;
use App\Modules\Chat\Contracts\ToolInterface;

/**
 * Returns candidates matching job requirements, pre-filtered from DB.
 *
 * The LLM queries this tool with a requirements matrix and gets back
 * a ranked list of matching candidates with real UUIDs and scores.
 * No text parsing of UUIDs needed — structured output only.
 */
class CandidatesTool implements ToolInterface
{
    use ToolTrait;

    /**
     * Approved requirement fields (task-wbs-016). Any other key supplied by
     * the model/user (e.g. email, phone, status, source, external_id,
     * raw_profile) is stripped before filtering so collection filters stay
     * limited to the approved field set.
     *
     * @var array<int,string>
     */
    public const APPROVED_FIELDS = ['skill', 'evidence_terms', 'weight', 'priority', 'category', 'min_experience'];

    /**
     * Keep only approved fields from each requirement; string requirements
     * become a bare `skill` requirement.
     *
     * @param  array<int,mixed>  $requirements
     * @return array<int,array<string,mixed>>
     */
    public static function filterApprovedRequirements(array $requirements): array
    {
        $normalized = [];
        foreach ($requirements as $req) {
            if (! is_array($req) && ! is_object($req)) {
                $req = ['skill' => (string) $req];
            }
            $req = is_object($req) ? (array) $req : $req;
            $approved = array_intersect_key($req, array_flip(self::APPROVED_FIELDS));
            if ($approved !== []) {
                $normalized[] = $approved;
            }
        }

        return $normalized;
    }

    public function name(): string
    {
        return 'candidates';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'talent';
    }

    public function definition(): array
    {
        return [
            'description' => 'Search stored candidate profiles across skills, education, software skills, and work history. Returns first-pass evidence rankings and search-coverage statistics; scores are retrieval signals, not proof of fit. Does not return contact details.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'job_requirements' => [
                        'type' => 'array',
                        'description' => 'Job requirements matrix (array of requirement objects)',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'skill' => ['type' => ['string', 'number', 'null']],
                                'evidence_terms' => [
                                    'type' => 'array',
                                    'description' => 'Distinctive Persian or English terms and aliases to search in stored profile evidence',
                                    'items' => ['type' => ['string', 'array', 'number', 'boolean', 'null']],
                                ],
                                'weight' => ['type' => ['number', 'string', 'integer', 'null']],
                                'priority' => ['type' => ['string', 'null'], 'enum' => ['required', 'important', 'nice_to_have', null]],
                                'category' => ['type' => ['string', 'null'], 'enum' => ['technical', 'cultural', 'experience', 'education', null]],
                                'min_experience' => ['type' => ['number', 'string', 'integer', 'null']],
                            ],
                            'required' => ['skill'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'limit' => [
                        'type' => ['integer', 'string', 'number', 'null'],
                        'description' => 'Maximum number of candidates to return',
                        'default' => 5,
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                ],
            ],
        ];
    }

    public function __invoke(array $arguments): array
    {
        $requirements = $arguments['job_requirements'] ?? [];
        if (is_object($requirements)) {
            $requirements = (array) $requirements;
        }
        if (! is_array($requirements)) {
            $requirements = [];
        }
        // Approved-fields allowlist (task-wbs-016): strip unapproved keys.
        $requirements = self::filterApprovedRequirements($requirements);
        $normalized = [];
        foreach ($requirements as $req) {
            if (! is_array($req) && ! is_object($req)) {
                $req = ['skill' => (string) $req];
            }
            $req = is_object($req) ? (array) $req : $req;
            if (isset($req['evidence_terms']) && is_string($req['evidence_terms'])) {
                $req['evidence_terms'] = [$req['evidence_terms']];
            }
            if (isset($req['weight'])) {
                $req['weight'] = is_numeric($req['weight']) ? (float) $req['weight'] : 0.5;
            }
            if (isset($req['min_experience']) && ! is_null($req['min_experience'])) {
                $req['min_experience'] = is_numeric($req['min_experience']) ? (float) $req['min_experience'] : null;
            }
            if (isset($req['skill']) && ! is_string($req['skill'])) {
                $req['skill'] = (string) $req['skill'];
            }
            $normalized[] = $req;
        }
        $requirements = $normalized;
        $limit = min((int) ($arguments['limit'] ?? 5), 50);
        if ($limit < 1) {
            $limit = 5;
        }

        if (empty($requirements)) {
            return [
                'matched_count' => 0,
                'matches' => [],
                'note' => 'Provide specific job requirements to search for matching candidates.',
            ];
        }

        $totalStoredProfiles = Candidate::count();

        // Search structured profile evidence without loading contact fields.
        $allCandidates = Candidate::where(function ($query) {
            $query->whereNull('status')->orWhereNotIn('status', ['archived', 'rejected']);
        })
            ->select(['id', 'full_name', 'source', 'status', 'skills', 'experience_years', 'education_level', 'raw_profile', 'created_at', 'updated_at'])
            ->get();

        if ($allCandidates->isEmpty()) {
            return [
                'matched_count' => 0,
                'matches' => [],
                'search_stats' => [
                    'data_source' => 'stored candidate profiles',
                    'searched_profiles' => 0,
                    'total_stored_profiles' => $totalStoredProfiles,
                    'returned_profiles' => 0,
                    'source_breakdown' => [],
                    'profile_field_coverage' => [],
                    'filters' => ['status excludes archived and rejected'],
                    'last_profile_updated_at' => null,
                ],
            ];
        }

        $matches = [];
        $sourceBreakdown = [];
        $coverage = [
            'with_skills' => 0,
            'with_education' => 0,
            'with_experience' => 0,
            'with_software_skills' => 0,
            'with_resume_text' => 0,
        ];
        $lastProfileUpdatedAt = null;

        foreach ($allCandidates as $candidate) {
            $evidence = $this->profileEvidence($candidate);
            $profile = $candidate->raw_profile ?? [];
            $source = trim((string) ($candidate->source ?? '')) ?: 'unknown';
            $sourceBreakdown[$source] = ($sourceBreakdown[$source] ?? 0) + 1;
            $coverage['with_skills'] += $evidence['skills'] !== [] ? 1 : 0;
            $coverage['with_education'] += $evidence['education'] !== [] ? 1 : 0;
            $coverage['with_experience'] += $evidence['experience'] !== [] ? 1 : 0;
            $coverage['with_software_skills'] += $evidence['software_skills'] !== [] ? 1 : 0;
            $coverage['with_resume_text'] += trim((string) ($profile['raw_text'] ?? '')) !== '' ? 1 : 0;
            $updatedAt = $candidate->updated_at ?? $candidate->created_at;
            if ($updatedAt !== null && ($lastProfileUpdatedAt === null || $updatedAt->greaterThan($lastProfileUpdatedAt))) {
                $lastProfileUpdatedAt = $updatedAt;
            }

            $sectionTexts = [
                'skills' => $this->normalize(implode(' ', $evidence['skills'])),
                'software_skills' => $this->normalize(implode(' ', $evidence['software_skills'])),
                'education' => $this->normalize(implode(' ', [...$evidence['education'], $candidate->education_level ?? ''])),
                'experience' => $this->normalize(implode(' ', $evidence['experience'])),
            ];

            $hits = [];
            $weightedScore = 0.0;
            $totalWeight = 0.0;
            foreach ($requirements as $req) {
                $skill = $req['skill'] ?? '';
                if (! is_string($skill) || trim($skill) === '') {
                    continue;
                }

                $terms = $this->requirementTerms($req);
                $category = $req['category'] ?? 'technical';
                $sections = match ($category) {
                    'education' => ['education'],
                    'experience' => ['experience'],
                    'cultural' => ['experience', 'skills'],
                    default => ['skills', 'software_skills', 'experience'],
                };
                $matchedTerms = [];
                $matchedSections = [];
                foreach ($terms as $term) {
                    $termSections = $this->evidenceSectionsForTerm($term, $sections, $sectionTexts);
                    if ($termSections !== []) {
                        $matchedTerms[] = $term;
                        $matchedSections = array_merge($matchedSections, $termSections);
                    }
                }
                $matchedSections = array_values(array_unique($matchedSections));
                $criterionScore = count($terms) > 0 ? count($matchedTerms) / count($terms) : 0.0;
                $weight = max(0.0, min(1.0, (float) ($req['weight'] ?? 0.5)));
                $weightedScore += $criterionScore * $weight;
                $totalWeight += $weight;

                $minExperience = isset($req['min_experience']) ? (float) $req['min_experience'] : null;
                $hits[] = [
                    'skill' => $skill,
                    'category' => $category,
                    'matched_terms' => $matchedTerms,
                    'matched_sections' => $matchedSections,
                    'evidence_found' => $matchedTerms !== [],
                    'minimum_total_experience_met' => $minExperience === null
                        ? null
                        : (float) ($candidate->experience_years ?? 0) >= $minExperience,
                    'weight' => $weight,
                ];
            }

            $relevanceScore = $totalWeight > 0 ? $weightedScore / $totalWeight : 0.0;
            if ($relevanceScore > 0) {
                $matches[] = [
                    'id' => (string) $candidate->id,
                    'uuid' => (string) $candidate->id,
                    'name' => trim((string) $candidate->full_name),
                    'skills' => $evidence['skills'],
                    'software_skills' => $evidence['software_skills'],
                    'education' => $evidence['education'],
                    'experience' => $evidence['experience'],
                    'experience_years' => $candidate->experience_years,
                    'requirement_hits' => $hits,
                    'relevance_score' => round($relevanceScore, 4),
                ];
            }
        }

        usort($matches, fn ($a, $b) => ($b['relevance_score'] <=> $a['relevance_score']) ?: ($a['id'] <=> $b['id']));
        $matchedCount = count($matches);
        $matches = array_slice($matches, 0, $limit);

        return [
            'matched_count' => $matchedCount,
            'matches' => $matches,
            'search_stats' => [
                'data_source' => 'stored candidate profiles',
                'searched_profiles' => $allCandidates->count(),
                'total_stored_profiles' => $totalStoredProfiles,
                'excluded_profiles' => $totalStoredProfiles - $allCandidates->count(),
                'matched_profiles' => $matchedCount,
                'returned_profiles' => count($matches),
                'source_breakdown' => $sourceBreakdown,
                'profile_field_coverage' => $coverage,
                'filters' => ['status excludes archived and rejected'],
                'last_profile_updated_at' => $lastProfileUpdatedAt?->toIso8601String(),
            ],
            'note' => 'Scores are first-pass evidence retrieval signals, not proof that a candidate meets a requirement. Total experience years do not establish years in a specific field. Review the returned education and experience evidence before making a shortlist.',
        ];
    }

    /**
     * @return array{skills: array<int,string>, software_skills: array<int,string>, education: array<int,string>, experience: array<int,string>}
     */
    private function profileEvidence(Candidate $candidate): array
    {
        $profile = $candidate->raw_profile ?? [];

        return [
            'skills' => array_slice($this->flattenStrings($candidate->skills ?? []), 0, 30),
            'software_skills' => array_slice($this->flattenStrings($profile['software_skills'] ?? []), 0, 20),
            'education' => array_slice(array_values(array_filter(array_map(function ($education): string {
                if (! is_array($education)) {
                    return '';
                }

                return $this->limitText(implode(' — ', array_filter([
                    $education['degree'] ?? null,
                    $education['field_of_study'] ?? null,
                ], fn ($value): bool => is_string($value) && trim($value) !== '')), 300);
            }, is_array($profile['education'] ?? null) ? $profile['education'] : []))), 0, 5),
            'experience' => array_slice(array_values(array_filter(array_map(function ($experience): string {
                if (! is_array($experience)) {
                    return '';
                }

                return $this->limitText(implode(' — ', array_filter([
                    $experience['title'] ?? null,
                    $experience['duration_years'] ?? null,
                    $experience['description'] ?? null,
                ], fn ($value): bool => is_scalar($value) && trim((string) $value) !== '')), 500);
            }, is_array($profile['experience'] ?? null) ? $profile['experience'] : []))), 0, 7),
        ];
    }

    /**
     * @param  array<string,mixed>  $requirement
     * @return array<int,string>
     */
    private function requirementTerms(array $requirement): array
    {
        $terms = $requirement['evidence_terms'] ?? [];
        if (! is_array($terms) || $terms === []) {
            $terms = preg_split('/[^\p{L}\p{N}]+/u', (string) ($requirement['skill'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        $stopWords = ['the', 'and', 'or', 'with', 'from', 'years', 'year', 'experience', 'minimum', 'required', 'in', 'of', 'to', 'a', 'an'];
        $normalized = [];
        foreach ($terms as $term) {
            if (! is_string($term)) {
                continue;
            }

            $term = $this->normalize($term);
            if ($term !== '' && ! in_array($term, $stopWords, true)) {
                $normalized[$term] = $term;
            }
        }

        return array_values($normalized);
    }

    /**
     * @return array<int,string>
     */
    private function flattenStrings(mixed $value): array
    {
        if (is_string($value) || is_numeric($value)) {
            $text = trim((string) $value);

            return $text === '' ? [] : [$this->limitText($text, 300)];
        }

        if (! is_array($value)) {
            return [];
        }

        $strings = [];
        foreach ($value as $item) {
            $strings = array_merge($strings, $this->flattenStrings($item));
        }

        return $strings;
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(str_replace(['ي', 'ك', '‌', 'ـ'], ['ی', 'ک', ' ', ''], $text));
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @param  array<int,string>  $sections
     * @param  array<string,string>  $sectionTexts
     * @return array<int,string>
     */
    private function evidenceSectionsForTerm(string $term, array $sections, array $sectionTexts): array
    {
        return array_values(array_filter(
            $sections,
            fn (string $section): bool => str_contains(' '.$sectionTexts[$section].' ', ' '.$term.' ')
        ));
    }

    private function limitText(string $text, int $length): string
    {
        $text = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/u', '[email removed]', $text) ?? $text;
        $text = preg_replace('/(?<!\d)\+?\d[\d\s().-]{7,}\d(?!\d)/u', '[phone removed]', $text) ?? $text;

        return mb_substr(trim($text), 0, $length);
    }
}
