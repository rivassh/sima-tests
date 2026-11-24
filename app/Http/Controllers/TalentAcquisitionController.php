<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Jobs\ScreenCandidateJob;
use App\Models\ScreeningResult;
use App\Models\Candidate;
use App\Models\CandidateAssessment;

/**
 * Controller for talent acquisition endpoints.
 *
 * Provides API endpoints for candidate screening and executive shortlisting.
 *
 * @package App\Http\Controllers
 */
class TalentAcquisitionController extends Controller
{
    /**
     * Dispatch candidate screening as an async queue job.
     *
     * @param Request $request HTTP request
     * @return JsonResponse JSON response with screening job identifier for polling
     */
    public function screen(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'source' => 'required|string',
            'candidate' => 'required|array',
            'job_requirements' => 'required|array',
            'job_requirements.title' => 'nullable|string',
            'job_requirements.required_skills' => 'nullable|array',
            'job_requirements.min_experience_years' => 'nullable|numeric',
            'job_requirements.requirements' => 'nullable|array',
            'job_requirements.requirements.*.skill' => 'nullable|string',
            'job_requirements.requirements.*.weight' => 'nullable|numeric',
            'job_requirements.requirements.*.min_experience' => 'nullable|numeric',
            'job_requirements.requirements.*.priority' => 'nullable|string',
            'job_requirements.requirements.*.category' => 'nullable|string',
            'job_requirements.requirements.*.description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $source = $data['source'];
        $candidatePayload = $data['candidate'];
        $jobRequirements = $data['job_requirements'];
        $externalId = $candidatePayload['candidate_id'] ?? $candidatePayload['external_id'] ?? '';

        // Resolve source parser to extract parsed profile (lightweight, fast)
        $factory = app(\App\Services\Talent\CandidateSourceFactory::class);
        $sourceParser = $factory->make($source);
        $parsedProfile = $sourceParser->parse($candidatePayload);

        // Create screening result record
        $screeningResult = ScreeningResult::create([
            'id' => ScreeningResult::generateId(),
            'source' => $source,
            'external_id' => (string) $externalId,
            'full_name' => $parsedProfile['full_name'] ?? '',
            'status' => ScreeningResult::STATUS_PENDING,
        ]);

        try {
            // Dispatch heavy screening job (2 LLM tool calls + 2 DB writes)
            // to the queue for async processing — does NOT block the HTTP request
            ScreenCandidateJob::dispatch([
                'source' => $source,
                'candidate' => $candidatePayload,
                'job_requirements' => $jobRequirements,
                'job_title' => $jobRequirements['title'] ?? null,
            ], $screeningResult->id);

            return response()->json([
                'success' => true,
                'job_id' => $screeningResult->id,
                'status' => 'pending',
                'message' => 'Screening job dispatched. Poll /api/talent/screening/{job_id} for results.',
            ], 202);
        } catch (\Exception $e) {
            $screeningResult->update(['status' => ScreeningResult::STATUS_FAILED, 'error_message' => $e->getMessage()]);

            return response()->json([
                'error' => 'Screening job dispatch failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Check the status of a screening job.
     *
     * @param Request $request HTTP request
     * @param string $jobId Screening result identifier
     * @return JsonResponse JSON response with screening status and results
     */
    public function screeningStatus(Request $request, string $jobId): JsonResponse
    {
        $result = ScreeningResult::find($jobId);

        if (!$result) {
            return response()->json([
                'error' => 'Not found',
                'message' => 'Screening result not found.',
            ], 404);
        }

        $response = [
            'success' => true,
            'job_id' => $result->id,
            'status' => $result->status,
        ];

        if ($result->status === ScreeningResult::STATUS_COMPLETED) {
            $response['candidate'] = [
                'id' => $result->candidate_id,
                'external_id' => $result->external_id,
                'full_name' => $result->full_name,
                'source' => $result->source,
            ];

            $response['assessment'] = $result->result_data['assessment_data'] ?? [];
        } elseif ($result->status === ScreeningResult::STATUS_FAILED) {
            $response['error'] = $result->error_message;
        }

        return response()->json($response, 200);
    }

    /**
     * Generate an executive shortlist for CEO/Deputy decision-making.
     *
     * @param Request $request HTTP request
     * @return JsonResponse JSON response with ranked top candidates
     */
    public function shortlistTop(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'candidate_ids' => 'required|array',
            'candidate_ids.*' => 'uuid',
            'job_requirements' => 'required|array',
            'limit' => 'nullable|integer|min:1|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $candidateIds = $data['candidate_ids'];
        $jobRequirements = $data['job_requirements'];
        $limit = $data['limit'] ?? 5;

        try {
            // Resolve the screening agent
            $agent = app(\App\Services\AI\Agents\CandidateScreeningAgent::class);

            // Generate executive shortlist (single LLM tool call, light I/O)
            $shortlist = $agent->generateShortlist([
                'candidate_ids' => $candidateIds,
                'job_requirements' => $jobRequirements,
                'limit' => $limit,
            ]);

            return response()->json([
                'success' => true,
                'shortlist' => $shortlist,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Shortlisting failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}