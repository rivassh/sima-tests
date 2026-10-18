<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Services\Talent\CandidateSourceFactory;
use App\Services\AI\Agents\CandidateScreeningAgent;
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
     * Screen a candidate against job requirements.
     *
     * @param Request $request HTTP request
     * @return JsonResponse JSON response with candidate profile and assessment scores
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

        try {
            // Resolve the appropriate source parser
            $factory = app(CandidateSourceFactory::class);
            $sourceParser = $factory->make($source);

            // Parse the raw payload into standardized format
            $parsedProfile = $sourceParser->parse($candidatePayload);

            // Resolve the screening agent
            $agent = app(CandidateScreeningAgent::class);

            // Run the screening agent with tool-calling
            $result = $agent->screen([
                'source' => $source,
                'candidate_payload' => $candidatePayload,
                'job_requirements' => $jobRequirements,
                'job_title' => $jobRequirements['title'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'candidate' => [
                    'id' => $result['candidate_id'],
                    'external_id' => $parsedProfile['external_id'] ?? '',
                    'full_name' => $parsedProfile['full_name'] ?? '',
                    'skills' => $parsedProfile['skills'] ?? [],
                    'source' => $source,
                ],
                'assessment' => [
                    'id' => $result['assessment_id'],
                    'technical_score' => $result['assessment_data']['technical_score'] ?? 0,
                    'cultural_score' => $result['assessment_data']['cultural_score'] ?? 0,
                    'overall_score' => $result['assessment_data']['overall_score'] ?? 0,
                    'reasoning' => $result['assessment_data']['reasoning'] ?? [],
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Screening failed',
                'message' => $e->getMessage(),
            ], 500);
        }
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
            // Retrieve candidates and their assessments from the database
            $candidates = Candidate::whereIn('id', $candidateIds)->get();
            $assessments = CandidateAssessment::whereIn('candidate_id', $candidateIds)->get();

            // Resolve the screening agent
            $agent = app(CandidateScreeningAgent::class);

            // Generate executive shortlist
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