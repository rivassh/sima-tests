<?php

namespace App\Http\Controllers\Examples;

use App\Services\Communication\EmailSimilarityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Example controller demonstrating EmailSimilarityService usage.
 */
class EmailSimilarityExampleController extends Controller
{
    public function __construct(
        protected EmailSimilarityService $similarityService
    ) {}

    /**
     * Check if email content is similar to previously sent emails.
     * 
     * POST /api/example/email-similarity/check
     * Body: { "content": "email content here", "threshold": 0.85 }
     */
    public function checkSimilarity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'threshold' => 'nullable|numeric|between:0,1',
        ]);

        $result = $this->similarityService->checkSimilarity(
            $validated['content'],
            ['threshold' => $validated['threshold'] ?? 0.85]
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Store email fingerprint after sending.
     * 
     * POST /api/example/email-similarity/store
     * Body: { "content": "email content here", "metadata": { "recipient": "...", "campaign": "..." } }
     */
    public function storeFingerprint(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'metadata' => 'nullable|array',
        ]);

        $fingerprint = $this->similarityService->storeFingerprint(
            $validated['content'],
            $validated['metadata'] ?? []
        );

        return response()->json([
            'success' => true,
            'data' => [
                'fingerprint' => $fingerprint,
            ],
        ]);
    }

    /**
     * Get similarity service statistics.
     * 
     * GET /api/example/email-similarity/stats
     */
    public function getStats(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->similarityService->getStats(),
        ]);
    }

    /**
     * Clear all stored fingerprints (admin only).
     * 
     * DELETE /api/example/email-similarity/clear
     */
    public function clearFingerprints(): JsonResponse
    {
        $this->similarityService->clearFingerprints();

        return response()->json([
            'success' => true,
            'message' => 'All fingerprints cleared',
        ]);
    }
}