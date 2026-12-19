<?php

namespace App\Modules\Chat\Tools;

use App\Jobs\ScreenCandidateJob;
use App\Models\Candidate;
use App\Models\ScreeningResult;
use App\Modules\Chat\Contracts\ToolInterface;
use App\Services\AI\Agents\CandidateScreeningAgent;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\Talent\CandidateSourceFactory;
use Illuminate\Support\Str;

/**
 * Tool to screen a candidate against job requirements.
 *
 * Allows the LLM to actively screen candidates found via RAG
 * against the user's specific requirements.
 */
class ScreenCandidateTool implements ToolInterface
{
    use ToolTrait;

    protected CandidateScreeningAgent $agent;

    public function __construct(
        LLMClientInterface $mimoAdapter,
        CandidateSourceFactory $sourceFactory
    ) {
        $this->agent = new CandidateScreeningAgent($mimoAdapter, $sourceFactory);
    }

    public function name(): string
    {
        return 'screen_candidate';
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
            'description' => 'Screen a specific candidate against job requirements. candidate_id must be an actual UUID returned by a prior candidates tool result (never a placeholder such as "UUID of the candidate"). This tool is only for screening a concrete candidate; do not call it to explain usage. Provide candidate_id and job_requirements matrix. Returns screening scores and reasoning.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'candidate_id' => [
                        'type' => 'string',
                        'description' => 'The UUID of the candidate to screen',
                    ],
                    'job_requirements' => [
                        'type' => 'array',
                        'description' => 'Job requirements matrix (array of requirement objects with skill, weight, priority, category)',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'skill' => ['type' => 'string'],
                                'weight' => ['type' => 'number'],
                                'priority' => ['type' => 'string', 'enum' => ['required', 'important', 'nice_to_have']],
                                'category' => ['type' => 'string', 'enum' => ['technical', 'cultural', 'experience', 'education']],
                                'min_experience' => ['type' => 'number'],
                            ],
                            'required' => ['skill'],
                        ],
                    ],
                    'job_title' => [
                        'type' => 'string',
                        'description' => 'Optional job title for the assessment context',
                    ],
                    'source' => [
                        'type' => 'string',
                        'description' => 'Source identifier (jobvision, linkedin, etc.)',
                        'default' => 'jobvision',
                    ],
                ],
                'required' => ['candidate_id', 'job_requirements'],
            ],
        ];
    }

    public function __invoke(array $arguments): array
    {
        $candidateId = $arguments['candidate_id'] ?? '';
        $jobRequirements = $arguments['job_requirements'] ?? [];
        $jobTitle = $arguments['job_title'] ?? 'Chat Request Screening';
        $source = $arguments['source'] ?? 'jobvision';

        if (empty($candidateId)) {
            return ['success' => false, 'error' => 'candidate_id is required'];
        }

        if (! Str::isUuid($candidateId)) {
            return [
                'success' => false,
                'error' => 'candidate_id must be a valid UUID (received: '.$candidateId.')',
            ];
        }

        if (! is_array($jobRequirements) || $jobRequirements === []) {
            return [
                'success' => false,
                'error' => 'job_requirements must contain at least one requirement with a non-empty skill',
            ];
        }

        $hasValidSkill = false;
        foreach ($jobRequirements as $requirement) {
            if (is_array($requirement) && isset($requirement['skill']) && is_string($requirement['skill']) && trim($requirement['skill']) !== '') {
                $hasValidSkill = true;
                break;
            }
        }

        if (! $hasValidSkill) {
            return [
                'success' => false,
                'error' => 'job_requirements must contain at least one requirement with a non-empty skill',
            ];
        }

        // Approved-fields allowlist (task-wbs-016/021): strip unapproved keys.
        $jobRequirements = CandidatesTool::filterApprovedRequirements($jobRequirements);

        // Load candidate from database
        $candidate = Candidate::find($candidateId);

        if (! $candidate) {
            return ['error' => "Candidate not found: {$candidateId}"];
        }

        // Prepare payload for screening agent
        $payload = [
            'source' => $source,
            'candidate' => [
                'candidate_id' => $candidate->external_id ?? $candidate->id,
                'personal_info' => ['candidate_id' => $candidate->external_id ?? $candidate->id],
                'skills' => $candidate->skills ?? [],
                'work_history' => $candidate->raw_profile['experience'] ?? [],
                'education_history' => $candidate->raw_profile['education'] ?? [],
                'public_profiles' => $candidate->raw_profile['public_profiles'] ?? [],
                'resume_text' => $candidate->raw_profile['raw_text'] ?? '',
            ],
            'job_requirements' => $jobRequirements,
            'job_title' => $jobTitle,
        ];

        try {
            // Async pipeline path (task-wbs-021): dispatch to queue with the
            // real LLM client; result polled via ScreeningResult job id.
            if (config('llm.screening.async', false)) {
                $screeningResult = ScreeningResult::create([
                    'id' => ScreeningResult::generateId(),
                    'source' => $source,
                    'external_id' => (string) ($candidate->external_id ?? ''),
                    'full_name' => (string) ($candidate->full_name ?? ''),
                    'status' => ScreeningResult::STATUS_PENDING,
                ]);

                try {
                    ScreenCandidateJob::dispatch($payload, $screeningResult->id)
                        ->onQueue((string) config('llm.screening.queue', 'default'));
                } catch (\Throwable $dispatchError) {
                    $screeningResult->update([
                        'status' => ScreeningResult::STATUS_FAILED,
                        'error_message' => $dispatchError->getMessage(),
                    ]);

                    return [
                        'success' => false,
                        'error' => 'Screening job dispatch failed: '.$dispatchError->getMessage(),
                        'candidate_id' => $candidateId,
                        'job_id' => $screeningResult->id,
                    ];
                }

                return [
                    'success' => true,
                    'queued' => true,
                    'candidate_id' => $candidateId,
                    'job_id' => $screeningResult->id,
                    'status' => ScreeningResult::STATUS_PENDING,
                ];
            }

            $result = $this->agent->screen($payload);

            return [
                'success' => true,
                'candidate_id' => $result['candidate_id'] ?? $candidateId,
                'assessment_id' => $result['assessment_id'] ?? null,
                'full_name' => $candidate->full_name,
                'technical_score' => $result['assessment_data']['technical_score'] ?? 0,
                'cultural_score' => $result['assessment_data']['cultural_score'] ?? 0,
                'overall_score' => $result['assessment_data']['overall_score'] ?? 0,
                'shortlisted' => $result['assessment_data']['shortlisted'] ?? false,
                'reasoning' => $result['assessment_data']['reasoning'] ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'candidate_id' => $candidateId,
            ];
        }
    }
}
