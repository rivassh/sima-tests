<?php

namespace App\Http\Controllers\AI;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Annotations as OA;

/**
 * HealthController — lightweight health-check endpoint.
 *
 * Returns a JSON payload with application metadata, including the
 * negotiated API version. This is the default health endpoint used
 * by Laravel's built-in health check and by Docker's HEALTHCHECK.
 *
 * @OA\Tag(
 *     name="Health",
 *     description="API health-check and status endpoints"
 * )
 * @OA\Info(
 *     title="simA API",
 *     version="1.0.0",
 *     description="simA AI Gateway API documentation"
 * )
 */
class HealthController
{
    /**
     * Return health status with API version metadata.
     *
     * Endpoint: GET /api/v1/health
     *
     * @OA\Get(
     *     path="/api/v1/health",
     *     tags={"Health"},
     *     summary="Health check",
     *     description="Return health status with API version metadata.",
     *     @OA\Response(
     *         response=200,
     *         description="Healthy",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", example="healthy"),
     *             @OA\Property(property="service", type="string", example="simA-ai-gateway"),
     *             @OA\Property(property="version", type="string", example="1.0.0"),
     *             @OA\Property(property="adapter", type="string", example="modular-mimo-adapter"),
     *             @OA\Property(property="api_version", type="string", example="1")
     *         )
     *     )
     * )
     */
    public function check(Request $request): JsonResponse
    {
        $version = $request->attributes->get('api_version', '1');

        return response()->json([
            'status' => 'healthy',
            'service' => 'simA-ai-gateway',
            'version' => '1.0.0',
            'adapter' => 'modular-mimo-adapter',
            'api_version' => $version,
        ]);
    }

    /**
     * Return queue health status with pending/failed job counts.
     *
     * Endpoint: GET /api/v1/queue/health
     *
     * @OA\Get(
     *     path="/api/v1/queue/health",
     *     tags={"Health"},
     *     summary="Queue health check",
     *     description="Return queue health status with pending/failed job counts.",
     *     @OA\Response(
     *         response=200,
     *         description="Queue health",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", example="ok"),
     *             @OA\Property(property="service", type="string", example="simA-queue"),
     *             @OA\Property(property="version", type="string", example="1.0.0"),
     *             @OA\Property(property="api_version", type="string", example="1"),
     *             @OA\Property(
     *                 property="queue",
     *                 type="object",
     *                 @OA\Property(property="driver", type="string", example="database"),
     *                 @OA\Property(property="pending", type="integer", example=0),
     *                 @OA\Property(property="failed", type="integer", example=0)
     *             )
     *         )
     *     )
     * )
     */
    public function queueHealth(Request $request): JsonResponse
    {
        $version = $request->attributes->get('api_version', '1');

        $queueHealth = [
            'driver' => config('queue.default'),
            'pending' => 0,
            'failed' => 0,
        ];

        try {
            $queueHealth['pending'] = DB::table('jobs')->count();
            $queueHealth['failed'] = DB::table('failed_jobs')->count();
        } catch (\Exception $e) {
            $queueHealth['error'] = 'Queue tables not available';
        }

        return response()->json([
            'status' => 'ok',
            'service' => 'simA-queue',
            'version' => '1.0.0',
            'api_version' => $version,
            'queue' => $queueHealth,
        ]);
    }
}