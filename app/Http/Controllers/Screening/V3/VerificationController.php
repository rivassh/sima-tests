<?php

namespace App\Http\Controllers\Screening\V3;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\RateLimiter;
use App\Http\Controllers\Controller;
use App\Services\Talent\Screening\V3\Contracts\VerificationEngineInterface;
use App\Services\Talent\Screening\V3\Contracts\SimaScreeningAdapterInterface;
use App\Services\Talent\Screening\V3\Security\ScreeningSecurityService;
use OpenApi\Annotations as OA;

/**
 * API Controller for v3.0 Deterministic Multi-Source Verification Engine.
 *
 * Provides strict JSON contract endpoint for verification:
 * POST /api/v3/screening/verify
 *
 * Input: { raw_dossier, target_entity }
 * Output: Strict JSON per VerificationOutputSchema.json
 *
 * Security features:
 * - Input size limits (1MB dossier, 500 claims max)
 * - PII redaction in logs
 * - Injection-safe parsing
 * - Rate limiting per entity_id
 * - Request timeout bounds
 *
 * @OA\Tag(
 *     name="Screening",
 *     description="v3.0 Deterministic Screening — verification, SIMA screening, schema"
 * )
 */
class VerificationController extends Controller
{
    /**
     * Verify a raw multi-source dossier using v3.0 deterministic engine.
     *
     * @param Request $request
     * @return JsonResponse Strict JSON output (no markdown, no commentary)
     *
     * @OA\Post(
     *     path="/api/v1/v3/screening/verify",
     *     tags={"Screening"},
     *     summary="Verify dossier",
     *     description="Verify a raw multi-source dossier using v3.0 deterministic engine.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"raw_dossier","target_entity"},
     *             @OA\Property(property="raw_dossier", type="object"),
     *             @OA\Property(property="target_entity", type="string", example="John Doe")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Verification result",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=422, description="Validation error"),
     *     @OA\Response(response=429, description="Rate limit exceeded"),
     *     @OA\Response(response=400, description="Security validation failed"),
     *     @OA\Response(response=500, description="Internal verification error")
     * )
     */
    public function verify(Request $request): JsonResponse
    {
        // Rate limiting per entity_id
        $entityId = $request->input('target_entity', 'unknown');
        $rateLimitKey = $this->security->getRateLimitKey($entityId);
        
        if (RateLimiter::tooManyAttempts($rateLimitKey, 60)) { // 60 requests per minute
            return response()->json([
                'error' => 'Rate limit exceeded',
                'message' => 'Too many verification requests for this entity. Please wait.',
            ], 429);
        }
        
        RateLimiter::hit($rateLimitKey, 60); // 60 second decay
        
        // Validate input
        $validator = Validator::make($request->all(), [
            'raw_dossier' => 'required|array',
            'raw_dossier.claims' => 'required|array',
            'raw_dossier.claims.*.attribute' => 'required|string',
            'raw_dossier.claims.*.value' => 'required|string',
            'raw_dossier.claims.*.source' => 'required|string|url',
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

        // Security validation and sanitization
        try {
            $rawDossier = $this->security->validateAndSanitizeInput($rawDossier, $targetEntity);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Security validation failed',
                'message' => $e->getMessage(),
            ], 400);
        }

        try {
            // Set processing timeout
            set_time_limit($this->security::DEFAULT_TIMEOUT_SECONDS);
            
            $result = $this->engine->verify($rawDossier, $targetEntity);
            
            // Verify output has no hedging words (defense in depth)
            $hedging = $this->security->containsHedging($result->curated_knowledge_snippet);
            if (!empty($hedging)) {
                // Log security event but don't fail - the engine should prevent this
                logger()->warning('Hedging words detected in verification output', [
                    'entity_id' => $targetEntity,
                    'hedging_words' => $hedging,
                ]);
            }
            
            // Return pure JSON - no markdown wrapping, no extra keys
            return response()->json($result, 200, [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Verification failed',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            // Log error without PII
            $redactedDossier = $this->security->redactPiiArray($rawDossier);
            logger()->error('Verification error', [
                'entity_id' => $targetEntity,
                'error' => $e->getMessage(),
                'dossier' => $redactedDossier,
            ]);
            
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
     *
     * @OA\Post(
     *     path="/api/v1/v3/screening/screen",
     *     tags={"Screening"},
     *     summary="SIMA screening",
     *     description="Screen a candidate using SIMA-compatible payload.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"source","candidate_payload"},
     *             @OA\Property(property="source", type="string", example="jobvision"),
     *             @OA\Property(property="candidate_payload", type="object"),
     *             @OA\Property(property="job_requirements", type="array"),
     *             @OA\Property(property="job_title", type="string")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="SIMA screening result",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
            logger()->error('SIMA screening error', [
                'error' => $e->getMessage(),
                'source' => $payload['source'] ?? 'unknown',
            ]);
            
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
     *
     * @OA\Get(
     *     path="/api/v1/v3/screening/schema",
     *     tags={"Screening"},
     *     summary="Verification schema",
     *     description="Get verification schema for client-side validation.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="JSON schema",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function schema(): JsonResponse
    {
        $schemaPath = base_path('app/Services/Talent/Screening/V3/Contracts/VerificationOutputSchema.json');
        $schema = json_decode(file_get_contents($schemaPath), true, 512, JSON_THROW_ON_ERROR);
        
        return response()->json($schema, 200, [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
