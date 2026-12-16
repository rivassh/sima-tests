<?php

namespace App\Services\AI\Agents;

use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\Talent\CandidateSourceFactory;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Candidate screening agent using AI agentic orchestration.
 *
 * Implements multi-step candidate screening workflow using MimoAdapterClient
 * with genuine OpenAI-compatible tool-calling to enrich profiles, evaluate fit,
 * and generate executive shortlists.
 *
 * @package App\Services\AI\Agents
 */
class CandidateScreeningAgent
{
    /** @var MimoAdapterClient */
    protected $mimoAdapter;

    /** @var CandidateSourceFactory */
    protected $sourceFactory;

    /**
     * CandidateScreeningAgent constructor.
     *
     * @param MimoAdapterClient $mimoAdapter The Mimo adapter client for LLM interactions
     * @param CandidateSourceFactory $sourceFactory Resolves candidate sources via factory
     */
    public function __construct(
        LLMClientInterface $mimoAdapter,
        CandidateSourceFactory $sourceFactory
    ) {
        $this->mimoAdapter = $mimoAdapter;
        $this->sourceFactory = $sourceFactory;
    }

    /**
     * Screen a candidate via tool-calling and persist results to database.
     *
     * Orchestrates the complete agentic workflow:
     * 1. Parse candidate via source factory
     * 2. LLM tool call: enrich_and_extract_profile (extract competencies, unify data)
     * 3. LLM tool call: evaluate_job_fit (calculate scores, reasoning)
     * 4. Persist Candidate and CandidateAssessment Eloquent models
     *
     * @param array $payload Incoming request payload
     * @param array $payload['source'] Source identifier ('jobvision', 'linkedin', etc.)
     * @param array $payload['candidate_payload'] Raw candidate data from source
     * @param array $payload['job_requirements'] Job requirements matrix
     * @param string $payload['job_title'] Optional job title for assessment
     *
     * @return array ['candidate_id' => int, 'assessment_id' => int, ...]
     */
    public function screen(array $payload): array
    {
        // Step 1: Parse candidate via source factory
        $source = $payload['source'] ?? '';
        $rawPayload = $payload['candidate_payload'] ?? $payload['candidate'] ?? $payload;

        try {
            $parser = $this->sourceFactory->make($source);
            $parsed = $parser->parse($rawPayload);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("Failed to parse candidate: {$e->getMessage()}");
        }

        // Step 2: Prepare tool-calling setup
        $tools = $this->toolOnly('enrich_and_extract_profile');

        // Step 3: First tool call - enrich_and_extract_profile
        $messages = $this->buildEnrichMessages($parsed);
        $enrichedResponse = $this->mimoAdapter->chatWithTools($messages, $tools);
        $enrichedData = $this->executeToolCall($enrichedResponse, 'enrich_and_extract_profile');

        if (!$enrichedData) {
            throw new InvalidArgumentException('Failed to extract profile via LLM tool call');
        }

        // Step 4: Build job requirements matrix for evaluation
        $jobRequirements = $this->buildRequirementsMatrix($payload['job_requirements'] ?? []);
        $jobTitle = $payload['job_title'] ?? $payload['job_requirements']['title'] ?? 'Unknown';

        // Step 5: Second tool call - evaluate_job_fit
        $messages = $this->buildEvaluateMessages($enrichedData, $jobRequirements);
        $evalResponse = $this->mimoAdapter->chatWithTools($messages, $this->toolOnly('evaluate_job_fit'));
        $assessmentData = $this->executeToolCall($evalResponse, 'evaluate_job_fit');

        if (!$assessmentData) {
            throw new InvalidArgumentException('Failed to evaluate job fit via LLM tool call');
        }

        // Step 6: Persist data to database
        $candidateId = $this->persistCandidate($parsed, $source, $enrichedData);
        $assessmentId = $this->persistAssessment($candidateId, $assessmentData, $jobTitle);

        return [
            'candidate_id' => $candidateId,
            'assessment_id' => $assessmentId,
            'enriched_data' => $enrichedData,
            'assessment_data' => $assessmentData,
        ];
    }

    /**
     * Generate executive shortlist for given candidate IDs.
     *
     * @param array $payload ['candidate_ids' => array, 'job_requirements' => array, 'limit' => int]
     *
     * @return array Shortlisted candidates with scores and reasoning
     */
    public function generateShortlist(array $payload): array
    {
        $candidateIds = $payload['candidate_ids'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];
        $limit = $payload['limit'] ?? 5;

        if (empty($candidateIds)) {
            return [];
        }

        // Fetch candidates and assessments from database
        $candidates = Candidate::whereIn('id', $candidateIds)->select('id', 'external_id', 'source', 'full_name', 'skills', 'raw_profile')->get();
        $assessments = CandidateAssessment::whereIn('candidate_id', $candidateIds)
            ->select('candidate_id', 'technical_score', 'cultural_score', 'overall_score', 'reasoning', 'shortlisted')
            ->orderBy('overall_score', 'desc')
            ->get()
            ->keyBy('candidate_id');

        // Prepare data for LLM
        $enrichedCandidates = [];
        foreach ($candidates as $candidate) {
            $enrichedCandidates[] = [
                'id' => $candidate->id,
                'external_id' => $candidate->external_id,
                'source' => $candidate->source,
                'name' => $candidate->full_name,
                'skills' => $candidate->skills,
                'experience' => $candidate->raw_profile['experience'] ?? [],
                'education' => $candidate->raw_profile['education'] ?? [],
                'public_profiles' => $candidate->raw_profile['public_profiles'] ?? [],
                'technical_score' => $assessments->get($candidate->id)->technical_score ?? 0,
                'cultural_score' => $assessments->get($candidate->id)->cultural_score ?? 0,
                'overall_score' => $assessments->get($candidate->id)->overall_score ?? 0,
                'reasoning' => $assessments->get($candidate->id)->reasoning ?? [],
                'shortlisted' => $assessments->get($candidate->id)->shortlisted ?? false,
            ];
        }

        $tools = $this->toolOnly('generate_executive_shortlist');

        // Third tool call - generate_executive_shortlist
        $messages = $this->buildShortlistMessages($enrichedCandidates, $jobRequirements, $limit);
        $shortlistResponse = $this->mimoAdapter->chatWithTools($messages, $tools);
        $shortlistResult = $this->executeToolCall($shortlistResponse, 'generate_executive_shortlist');

        return $shortlistResult['shortlist'] ?? [];
    }

    /**
     * Execute a tool call from LLM response.
     *
     * @param mixed $response LLM response from MimoAdapterClient (ResponseInterface or raw array)
     * @param string $expectedToolName Name of expected tool
     *
     * @return mixed Tool call result
     */
    protected function executeToolCall($response, string $expectedToolName): mixed
    {
        // Get raw response data (includes tool_calls)
        $raw = null;

        if (is_array($response)) {
            $raw = $response;
        } elseif (is_object($response) && method_exists($response, 'getRaw')) {
            $raw = $response->getRaw();
        }

        if (!$raw) {
            return null;
        }

        // Parse tool_calls from raw response structure
        $toolCalls = [];

        if (isset($raw['choices'][0]['message']['tool_calls'])) {
            $toolCalls = $raw['choices'][0]['message']['tool_calls'];
        } elseif (isset($raw['choices'][0]['message']['content'])) {
            // Fallback for responses without tool_calls
            $content = $raw['choices'][0]['message']['content'] ?? '';
            if ($content) {
                return $this->parseJsonContent($content);
            }
            return null;
        }

        // Find expected tool call
        foreach ($toolCalls as $toolCall) {
            if ($toolCall['function']['name'] === $expectedToolName) {
                $arguments = $toolCall['function']['arguments'] ?? '{}';
                return $this->parseJsonContent($arguments);
            }
        }

        // Do not silently swallow a tool-name mismatch: this would turn a wrong
        // LLM choice into a 0.0 score without any visible signal. Surface it so
        // the caller can either retry or decide the candidate genuinely failed.
        $got = $toolCalls ? implode(', ', array_map(fn ($tc) => $tc['function']['name'], $toolCalls)) : 'no tool call';
        throw new \InvalidArgumentException(
            "LLM returned a tool call but not '$expectedToolName': got [$got]"
        );
    }

    /**
     * Parse JSON content string safely.
     *
     * @param string $content
     *
     * @return mixed Parsed JSON or null if parsing fails
     */
    protected function parseJsonContent(string $content): mixed
    {
        $content = trim($content);

        if (empty($content)) {
            return null;
        }

        // Try direct JSON decode first
        $parsed = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $parsed;
        }

        // Extract JSON from markdown code block if present
        if (preg_match('/```json\s*(.*?)\s*```/s', $content, $matches)) {
            $jsonContent = $matches[1];
            $parsed = json_decode($jsonContent, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $parsed;
            }
        }

        // Fallback: extract JSON-like content from text
        if (preg_match('/\{.*\}/s', $content, $matches)) {
            $jsonContent = $matches[0];
            $parsed = json_decode($jsonContent, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * Build tool definitions for LLM tool-calling.
     *
     * @return array Tools array compatible with OpenAI tool-calling
     */
    protected function buildTools(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'enrich_and_extract_profile',
                    'description' => 'Extracts unified candidate competency data from standardized profile and public links. Call it with the enriched profile you derived from the standardized profile: competencies, normalized skills, and structured experience/education data.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'enriched_profile' => [
                                'type' => 'object',
                                'description' => 'The enriched candidate profile',
                                'properties' => [
                                    'full_name' => ['type' => 'string', 'description' => 'Candidate full name as written in the source profile'],
                                    'core_competencies' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Seniority and role competencies'],
                                    'normalized_skills' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Unified skill list, keeping the original language of the CV'],
                                    'experience' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'title' => ['type' => 'string'],
                                                'company' => ['type' => 'string'],
                                                'duration_years' => ['type' => 'number', 'description' => 'Total years of experience'],
                                                'description' => ['type' => 'string']
                                            ]
                                        ]
                                    ],
                                    'education' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'degree' => ['type' => 'string'],
                                                'institution' => ['type' => 'string'],
                                                'field_of_study' => ['type' => 'string'],
                                                'graduation_date' => ['type' => 'string']
                                            ]
                                        ]
                                    ],
                                    'raw_text' => ['type' => 'string']
                                ],
                                'required' => ['full_name', 'normalized_skills', 'experience', 'education']
                            ]
                        ],
                        'required' => ['enriched_profile']
                    ]
                ]
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'evaluate_job_fit',
                    'description' => 'Evaluates candidate against the job requirements matrix and returns technical, cultural, overall scores (0.0-1.0) with detailed justification and reasoning. Call it with the evaluation RESULT, not with the inputs.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'technical_score' => [
                                'type' => 'number',
                                'minimum' => 0,
                                'maximum' => 1,
                                'description' => 'Technical competency fit score between 0.0 and 1.0'
                            ],
                            'cultural_score' => [
                                'type' => 'number',
                                'minimum' => 0,
                                'maximum' => 1,
                                'description' => 'Cultural and soft-skill fit score between 0.0 and 1.0'
                            ],
                            'overall_score' => [
                                'type' => 'number',
                                'minimum' => 0,
                                'maximum' => 1,
                                'description' => 'Overall fit score between 0.0 and 1.0'
                            ],
                            'reasoning' => [
                                'type' => 'object',
                                'description' => 'Justification for the decision',
                                'properties' => [
                                    'technical' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'skill' => ['type' => 'string'],
                                                'met' => ['type' => 'boolean'],
                                                'evidence' => ['type' => 'string']
                                            ]
                                        ],
                                        'description' => 'Per-requirement verdict taken from the candidate profile, quoting the evidence'
                                    ],
                                    'cultural' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'aspect' => ['type' => 'string'],
                                                'met' => ['type' => 'boolean'],
                                                'evidence' => ['type' => 'string']
                                            ]
                                        ]
                                    ],
                                    'summary' => ['type' => 'string']
                                ],
                                'required' => ['technical', 'summary']
                            ],
                            'shortlisted' => [
                                'type' => 'boolean',
                                'description' => 'True when every required requirement is met'
                            ]
                        ],
                        'required' => ['technical_score', 'cultural_score', 'overall_score', 'reasoning', 'shortlisted']
                    ]
                ]
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'generate_executive_shortlist',
                    'description' => 'Generates top-k ranked executive shortlist with rationale for CEO/Deputy decision-making. Call it with the ranked shortlist, not with the candidate ids.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'shortlist' => [
                                'type' => 'array',
                                'description' => 'Ranked shortlist, best first',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'candidate_id' => ['type' => 'string'],
                                        'name' => ['type' => 'string'],
                                        'rank' => ['type' => 'number'],
                                        'overall_score' => ['type' => 'number'],
                                        'rationale' => ['type' => 'string']
                                    ],
                                    'required' => ['candidate_id', 'rank', 'rationale']
                                ]
                            ]
                        ],
                        'required' => ['shortlist']
                    ]
                ]
            ]
        ];
    }

    /**
     * Build a tool array containing only the named tool.
     *
     * Each screening step sends exactly the tool it needs, so the LLM cannot
     * pick a sibling tool and return its payload where a score is expected.
     *
     * @param string $name Tool name
     *
     * @return array Single-element tools array
     */
    protected function toolOnly(string $name): array
    {
        foreach ($this->buildTools() as $tool) {
            if (($tool['function']['name'] ?? null) === $name) {
                return [$tool];
            }
        }

        return [];
    }

    /**
     * Build messages for profile enrichment tool call.
     *
     * @param array $parsedProfile Standardized candidate profile
     *
     * @return array Messages array for LLM
     */
    protected function buildEnrichMessages(array $parsedProfile): array
    {
        return [
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Extract unified competency data from the standardized profile and report it by calling the enrich_and_extract_profile function. Do NOT call any other function. Its single argument is enriched_profile: full_name, core_competencies, normalized_skills, experience and education, keeping the language of the CV.'
            ],
            [
                'role' => 'user',
                'content' => 'Please enrich and extract competency data from this standardized candidate profile. I have already parsed the profile - use the enrich_and_extract_profile tool to process it:' . json_encode($parsedProfile)
            ]
        ];
    }

    /**
     * Build messages for job fit evaluation tool call.
     *
     * @param array $enrichedData Enriched candidate profile
     * @param array $requirementsMatrix Job requirements matrix
     *
     * @return array Messages array for LLM
     */
    protected function buildEvaluateMessages(array $enrichedData, array $requirementsMatrix): array
    {
        return [
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Assess the candidate fit against the job requirements and report the result by calling the evaluate_job_fit function. Do NOT call any other function. The evaluate_job_fit arguments are the evaluation RESULT: technical_score, cultural_score, overall_score (each 0.0-1.0), reasoning (with a per-requirement technical verdict and a summary) and shortlisted. Never pass the enriched profile or the requirements matrix back as arguments.'
            ],
            [
                'role' => 'user',
                'content' => 'Please evaluate this candidate against the job requirements. The enriched candidate data and the requirements matrix are below - read them, then call evaluate_job_fit with your scores and reasoning.' . json_encode(['enriched_data' => $enrichedData, 'requirements_matrix' => $requirementsMatrix])
            ]
        ];
    }

    /**
     * Build messages for executive shortlist generation tool call.
     *
     * @param array $candidates Array of candidate data with scores
     * @param array $requirementsMatrix Job requirements matrix
     * @param int $limit Maximum candidates to return
     *
     * @return array Messages array for LLM
     */
    protected function buildShortlistMessages(array $candidates, array $requirementsMatrix, int $limit): array
    {
        return [
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter preparing an executive shortlist for CEO/Deputy decision-making. The candidates below have already been screened and scored by the technical pipeline. Rank the provided candidates by overall fit (best first), up to "limit" entries, and emit that ranking via the generate_executive_shortlist function. Preserve each candidate\'s real name and score; do not fabricate values.'
            ],
            [
                'role' => 'user',
                'content' => 'Generate an executive shortlist, best first, for the candidates below. Each already carries its screening scores and reasoning. Use the generate_executive_shortlist function with the shortlist array (rank, candidate_id, name, overall_score, rationale).' . json_encode(['candidates' => $candidates, 'limit' => $limit, 'requirements_matrix' => $requirementsMatrix])
            ]
        ];
    }

    /**
     * Build job requirements matrix from input data.
     *
     * Three shapes are accepted:
     *   - a list of requirement objects (already the matrix)
     *   - `['requirements' => [...]]` (the weighted matrix under a key)
     *   - `['required_skills' => [...], 'min_experience_years' => N]` (flat)
     *
     * @param array $requirementsInput Raw requirements input
     *
     * @return array Normalized requirements matrix
     */
    protected function buildRequirementsMatrix(array $requirementsInput): array
    {
        if ($requirementsInput === []) {
            return [];
        }

        if (array_is_list($requirementsInput)) {
            return array_values($requirementsInput);
        }

        $explicit = $requirementsInput['requirements'] ?? null;

        if (is_array($explicit) && $explicit !== []) {
            return array_values($explicit);
        }

        $skills = (array) ($requirementsInput['required_skills'] ?? []);

        if ($skills === []) {
            return [];
        }

        $minExperience = (int) ($requirementsInput['min_experience_years'] ?? 0);

        $matrix = [];

        foreach ($skills as $skill) {
            $matrix[] = [
                'skill' => is_array($skill) ? ($skill['skill'] ?? json_encode($skill)) : $skill,
                'weight' => 1.0,
                'min_experience' => $minExperience,
                'priority' => 'required',
                'category' => 'technical',
            ];
        }

        return $matrix;
    }

    /**
     * Persist candidate to database.
     *
     * @param array $parsedProfile Parsed candidate profile
     * @param string $source Source identifier
     * @param array $enrichedData Enriched candidate data
     *
     * @return string Candidate UUID
     */
    protected function persistCandidate(array $parsedProfile, string $source, array $enrichedData): string
    {
        // Merge parsed and enriched data for raw_profile storage
        $rawProfile = array_merge($parsedProfile, $enrichedData);

        $externalId = (string) ($parsedProfile['external_id'] ?? '');

        // Candidates crawled from a source already exist in the table, so the
        // screening pass must upsert on (external_id, source) instead of
        // inserting a duplicate row.
        $candidate = Candidate::firstOrNew([
            'external_id' => $externalId,
            'source' => $source,
        ]);

        if (! $candidate->exists) {
            $candidate->id = (string) Str::uuid();
        }

        $candidate->fill([
            'full_name' => $parsedProfile['full_name'] ?? '',
            'skills' => $parsedProfile['skills'] ?? [],
            'raw_profile' => array_merge(
                (array) ($candidate->raw_profile ?? []),
                $rawProfile
            ),
        ])->save();

        return $candidate->id;
    }

    /**
     * Persist assessment to database.
     *
     * @param string $candidateId Candidate database ID
     * @param array $assessmentData Assessment data from LLM
     * @param string $jobTitle Job title for assessment context
     *
     * @return string Assessment UUID
     */
    protected function persistAssessment(string $candidateId, array $assessmentData, string $jobTitle): string
    {
        // Validate/normalize LLM scores (task-wbs-022): clamp to [0,1],
        // derive overall as the mean when absent/invalid.
        $sanitized = ScreeningScoreValidator::sanitize($assessmentData);
        $technicalScore = $sanitized['technical_score'];
        $culturalScore = $sanitized['cultural_score'];
        $overallScore = $sanitized['overall_score'];

        $assessment = CandidateAssessment::create([
            'id' => Str::uuid()->toString(),
            'candidate_id' => $candidateId,
            'job_title' => $jobTitle,
            'technical_score' => $technicalScore,
            'cultural_score' => $culturalScore,
            'overall_score' => $overallScore,
            'reasoning' => $sanitized['reasoning'],
            'shortlisted' => $sanitized['shortlisted'],
        ]);

        return $assessment->id;
    }
}