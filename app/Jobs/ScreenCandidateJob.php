<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Models\ScreeningResult;
use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\Talent\CandidateSourceFactory;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Screen a candidate via tool-calling and persist results to database.
 *
 * This job implements ShouldQueue to offload the heavy synchronous processing
 * (LLM tool calls, DB writes, parsing) from the HTTP request lifecycle.
 *
 * @package App\Jobs
 */
class ScreenCandidateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Batchable;

    /** @var array Payload data */
    protected array $payload;

    /** @var string|null Job ID for result tracking */
    public string $jobId;

    /**
     * Create a new job instance.
     *
     * @param array $payload Request payload
     * @param string|null $jobId Pre-allocated screening result id (from controller)
     */
    public function __construct(array $payload, ?string $jobId = null)
    {
        $this->payload = $payload;
        $this->jobId = $jobId ?? ScreeningResult::generateId();
    }

    /**
     * Execute the job.
     *
     * @return array Screening results
     */
    public function handle(): array
    {
        // Mark job as processing
        ScreeningResult::query()->where('id', $this->jobId)->update([
            'status' => ScreeningResult::STATUS_PROCESSING,
            'job_id' => $this->jobId,
        ]);

        try {
            // Resolve the appropriate source parser
            $factory = app(CandidateSourceFactory::class);
            $source = $this->payload['source'] ?? '';
            $candidatePayload = $this->payload['candidate'] ?? [];
            $jobRequirements = $this->payload['job_requirements'] ?? [];

            $sourceParser = $factory->make($source);
            $parsedProfile = $sourceParser->parse($candidatePayload);

            // Resolve the screening agent
            $agent = app(\App\Services\AI\Agents\CandidateScreeningAgent::class);

            // Run screening agent with tool-calling (2 LLM tool calls + 2 DB writes)
            $result = $agent->screen([
                'source' => $source,
                'candidate_payload' => $candidatePayload,
                'job_requirements' => $jobRequirements,
                'job_title' => $jobRequirements['title'] ?? null,
            ]);

            // Persist data to database directly
            $candidateId = $result['candidate_id'];
            $assessmentId = $result['assessment_id'];

            // Create screening result record
            ScreeningResult::query()->where('id', $this->jobId)->update([
                'status' => ScreeningResult::STATUS_COMPLETED,
                'source' => $source,
                'external_id' => $parsedProfile['external_id'] ?? '',
                'full_name' => $parsedProfile['full_name'] ?? '',
                'candidate_id' => $candidateId,
                'assessment_id' => $assessmentId,
                'result_data' => $result,
            ]);

            return [
                'candidate_id' => $candidateId,
                'assessment_id' => $assessmentId,
                'enriched_data' => $result['enriched_data'] ?? [],
                'assessment_data' => $result['assessment_data'] ?? [],
            ];
        } catch (\Exception $e) {
            // Store error in screening result
            ScreeningResult::query()->where('id', $this->jobId)->update([
                'status' => ScreeningResult::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}