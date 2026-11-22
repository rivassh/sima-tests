<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Jobs\ScreenCandidateJob;
use App\Models\ScreeningResult;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Talent Acquisition",
 *     description="Talent acquisition — screen, shortlist, screening status"
 * )
 */
class TalentAcquisitionController extends Controller
{
    /**
     * Dispatch candidate screening as an async queue job.
     *
     * @OA\Post(
     *     path="/api/v1/talent/screen",
     *     tags={"Talent Acquisition"},
     *     summary="Dispatch screening",
     *     description="Dispatch candidate screening as an async queue job.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"source","candidate","job_requirements"},
     *             @OA\Property(property="source", type="string"),
     *             @OA\Property(property="candidate", type="object"),
     *             @OA\Property(property="job_requirements", type="object")
     *         )
     *     ),
     *     @OA\Response(
     *         response=202,
     *         description="Screening job dispatched",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=422, description="Validation error"),
     *     @OA\Response(response=500, description="Dispatch failed")
     * )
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
     * @OA\Get(
     *     path="/api/v1/talent/screening/{jobId}",
     *     tags={"Talent Acquisition"},
     *     summary="Screening status",
     *     description="Check the status of a screening job.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="jobId",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Screening status",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Screening result not found")
     * )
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
     * @OA\Post(
     *     path="/api/v1/talent/shortlist-top",
     *     tags={"Talent Acquisition"},
     *     summary="Generate shortlist",
     *     description="Generate an executive shortlist for CEO/Deputy decision-making.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"candidate_ids","job_requirements"},
     *             @OA\Property(property="candidate_ids", type="array"),
     *             @OA\Property(property="job_requirements", type="object"),
     *             @OA\Property(property="limit", type="integer", example=5)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Shortlist generated",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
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