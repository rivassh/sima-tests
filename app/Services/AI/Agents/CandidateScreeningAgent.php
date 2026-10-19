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
        $rawPayload = $payload['candidate_payload'] ?? $payload;

        try {
            $parser = $this->sourceFactory->make($source);
            $parsed = $parser->parse($rawPayload);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("Failed to parse candidate: {$e->getMessage()}");
        }

        // Step 2: Prepare tool-calling setup
        $tools = $this->buildTools();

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
        $evalResponse = $this->mimoAdapter->chatWithTools($messages, $tools);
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
        $candidates = Candidate::whereIn('id', $candidateIds)->get();
        $assessments = CandidateAssessment::whereIn('candidate_id', $candidateIds)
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
                'name' => $candidate->name,
                'skills' => $candidate->skills,
                'experience' => $candidate->raw_profile['experience'] ?? [],
                'education' => $candidate->raw_profile['education'] ?? [],
                'public_profiles' => $candidate->raw_profile['public_profiles'] ?? [],
                'technical_score' => $assessments[$candidate->id]->technical_score ?? 0,
                'cultural_score' => $assessments[$candidate->id]->cultural_score ?? 0,
                'overall_score' => $assessments[$candidate->id]->overall_score ?? 0,
                'reasoning' => $assessments[$candidate->id]->reasoning ?? [],
                'shortlisted' => $assessments[$candidate->id]->shortlisted,
            ];
        }

        $tools = $this->buildTools();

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

        // If no expected tool found but there's a tool call, try to parse any
        if (!empty($toolCalls)) {
            $toolCall = $toolCalls[0];
            $arguments = $toolCall['function']['arguments'] ?? '{}';
            return $this->parseJsonContent($arguments);
        }

        return null;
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
                    'description' => 'Extracts unified candidate competency data from standardized profile and public links. Returns enriched profile with competencies, normalized skills, and structured experience/education data.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'profile' => [
                                'type' => 'object',
                                'description' => 'Standardized candidate profile with external_id, full_name, skills, experience, education, public_profiles, raw_text'
                            ],
                            'public_links' => [
                                'type' => 'array',
                                'description' => 'Array of public profile links (LinkedIn, etc.) for additional context'
                            ]
                        ],
                        'required' => ['profile', 'public_links']
                    ]
                ]
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'evaluate_job_fit',
                    'description' => 'Evaluates candidate against job requirements matrix and returns technical, cultural, overall scores (0.0-1.0) with detailed justification and reasoning.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'enriched_data' => [
                                'type' => 'object',
                                'description' => 'Enriched candidate profile data from enrich_and_extract_profile tool'
                            ],
                            'requirements_matrix' => [
                                'type' => 'array',
                                'description' => 'Array of job requirement objects with skill, weight, min_experience, priority'
                            ]
                        ],
                        'required' => ['enriched_data', 'requirements_matrix']
                    ]
                ]
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'generate_executive_shortlist',
                    'description' => 'Generates top-k ranked executive shortlist with rationale for CEO/Deputy decision-making. Returns candidates sorted by overall_score with executive decision rationale.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'candidate_ids' => [
                                'type' => 'array',
                                'description' => 'Array of candidate database IDs to evaluate'
                            ],
                            'limit' => [
                                'type' => 'number',
                                'description' => 'Maximum number of candidates to return (default: 5, max: 10)',
                                'minimum' => 1,
                                'maximum' => 10
                            ]
                        ],
                        'required' => ['candidate_ids', 'limit']
                    ]
                ]
            ]
        ];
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
                'content' => 'You are an expert technical recruiter. Use the enrich_and_extract_profile function to extract unified competency data from the standardized profile. Extract key skills, normalize experience and education data, and identify patterns for candidate matching. Always call the tool to process the profile.'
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
                'content' => 'You are an expert technical recruiter. Use the evaluate_job_fit function to assess candidate fit against job requirements. Provide comprehensive evaluation with technical competency scores, cultural alignment scores, overall score (0.0-1.0), and detailed reasoning for hiring decision.'
            ],
            [
                'role' => 'user',
                'content' => 'Please evaluate this candidate against the job requirements. Use the evaluate_job_fit function with the enriched candidate data and requirements matrix.' . json_encode(['enriched_data' => $enrichedData, 'requirements_matrix' => $requirementsMatrix])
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
                'content' => 'You are an expert technical recruiter preparing an executive shortlist for CEO/Deputy decision-making. Use the generate_executive_shortlist function to rank candidates by overall fit score and provide compelling rationale for top selections. Focus on strategic impact and leadership potential.'
            ],
            [
                'role' => 'user',
                'content' => 'Please generate an executive shortlist for these evaluated candidates. Use the generate_executive_shortlist function with candidate IDs, limit, and job requirements matrix. Candidates have already been scored and evaluated.' . json_encode(['candidate_ids' => array_column($candidates, 'id'), 'limit' => $limit, 'requirements_matrix' => $requirementsMatrix])
            ]
        ];
    }

    /**
     * Build job requirements matrix from input data.
     *
     * @param array $requirementsInput Raw requirements input
     *
     * @return array Normalized requirements matrix
     */
    protected function buildRequirementsMatrix(array $requirementsInput): array
    {
        $matrix = [];

        if (!empty($requirementsInput)) {
            $matrix = $requirementsInput;
        } elseif (isset($requirementsInput['required_skills'])) {
            // Flatten to simple requirement objects
            $skills = (array) $requirementsInput['required_skills'];
            $minExperience = (int) ($requirementsInput['min_experience_years'] ?? 0);

            foreach ($skills as $skill) {
                $matrix[] = [
                    'skill' => $skill,
                    'weight' => 1.0,
                    'min_experience' => $minExperience,
                    'priority' => 'required',
                    'category' => 'technical'
                ];
            }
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

        $candidate = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => $parsedProfile['external_id'] ?? '',
            'source' => $source,
            'full_name' => $parsedProfile['full_name'] ?? '',
            'skills' => $parsedProfile['skills'] ?? [],
            'raw_profile' => $rawProfile,
        ]);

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
        // Calculate overall score if not provided (fallback)
        $technicalScore = $assessmentData['technical_score'] ?? 0;
        $culturalScore = $assessmentData['cultural_score'] ?? 0;
        $overallScore = $assessmentData['overall_score'] ?? ($technicalScore + $culturalScore) / 2;

        $assessment = CandidateAssessment::create([
            'id' => Str::uuid()->toString(),
            'candidate_id' => $candidateId,
            'job_title' => $jobTitle,
            'technical_score' => $technicalScore,
            'cultural_score' => $culturalScore,
            'overall_score' => $overallScore,
            'reasoning' => $assessmentData['reasoning'] ?? $assessmentData['justification'] ?? [],
            'shortlisted' => $assessmentData['shortlisted'] ?? false,
        ]);

        return $assessment->id;
    }
}