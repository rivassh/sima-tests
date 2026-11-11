<?php

namespace App\Http\Controllers\Screening\V3;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Services\Talent\Screening\V3\Contracts\VerificationEngineInterface;
use App\Services\Talent\Screening\V3\Contracts\SimaScreeningAdapterInterface;

/**
 * API Controller for v3.0 Deterministic Multi-Source Verification Engine.
 * 
 * Provides strict JSON contract endpoint for verification:
 * POST /api/v3/screening/verify
 * 
 * Input: { raw_dossier, target_entity }
 * Output: Strict JSON per VerificationOutputSchema.json
 */
class VerificationController extends Controller
{
    public function __construct(
        private VerificationEngineInterface $engine,
        private SimaScreeningAdapterInterface $adapter
    ) {}

    /**
     * Verify a raw multi-source dossier using v3.0 deterministic engine.
     * 
     * @param Request $request
     * @return JsonResponse Strict JSON output (no markdown, no commentary)
     */
    public function verify(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'raw_dossier' => 'required|array',
            'raw_dossier.claims' => 'required|array',
            'raw_dossier.claims.*.attribute' => 'required|string',
            'raw_dossier.claims.*.value' => 'required|string',
            'raw_dossier.claims.*.source' => 'required|string',
            'target_entity' => 'required|string|min:1|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $rawDossier = $data['raw_dossier'];
        $targetEntity = $data['target_entity'];

        try {
            $result = $this->engine->verify($rawDossier, $targetEntity);
            
            // Return pure JSON - no markdown wrapping, no extra keys
            return response()->json($result, 200, [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Verification failed',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Internal verification error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Screen a candidate using SIMA-compatible payload (backward-compatible).
     * 
     * @param Request $request
     * @return JsonResponse Backward-compatible SIMA screening result
     */
    public function screenSima(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'source' => 'required|string',
            'candidate_payload' => 'required|array',
            'candidate_payload.candidate_id' => 'nullable|string',
            'candidate_payload.external_id' => 'nullable|string',
            'candidate_payload.full_name' => 'nullable|string',
            'candidate_payload.skills' => 'nullable|array',
            'candidate_payload.experience_years' => 'nullable|numeric',
            'candidate_payload.work_history' => 'nullable|array',
            'candidate_payload.education_history' => 'nullable|array',
            'candidate_payload.public_profiles' => 'nullable|array',
            'job_requirements' => 'nullable|array',
            'job_title' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $validator->errors(),
            ], 422);
        }

        $payload = $validator->validated();

        try {
            $result = $this->adapter->screen($payload);
            
            return response()->json([
                'success' => true,
                'data' => $result,
            ], 200, [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Screening failed',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Internal screening error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get verification schema for client-side validation.
     * 
     * @return JsonResponse JSON schema
     */
    public function schema(): JsonResponse
    {
        $schemaPath = base_path('app/Services/Talent/Screening/V3/Contracts/VerificationOutputSchema.json');
        $schema = json_decode(file_get_contents($schemaPath), true, 512, JSON_THROW_ON_ERROR);
        
        return response()->json($schema, 200, [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
