<?php

namespace App\Http\Controllers\AI;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * HealthController — lightweight health-check endpoint.
 *
 * Returns a JSON payload with application metadata, including the
 * negotiated API version. This is the default health endpoint used
 * by Laravel's built-in health check and by Docker's HEALTHCHECK.
 */
class HealthController
{
    /**
     * Return health status with API version metadata.
     *
     * Endpoint: GET /api/v1/health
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