<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\Contracts\LLMClientInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    protected LLMClientInterface $llmClient;

    public function __construct(LLMClientInterface $llmClient)
    {
        $this->llmClient = $llmClient;
    }

    public function check(Request $request): JsonResponse
    {
        $isHealthy = $this->llmClient->healthCheck();
        $version = $request->attributes->get('api_version', '1');

        return response()->json([
            'status' => $isHealthy ? 'healthy' : 'unhealthy',
            'service' => 'simA-ai-gateway',
            'version' => '1.0.0',
            'adapter' => 'modular-mimo-adapter',
            'api_version' => $version,
        ], $isHealthy ? 200 : 503);
    }

    public function listModels(): JsonResponse
    {
        $models = $this->llmClient->listModels();

        return response()->json([
            'models' => $models,
        ]);
    }

    public function keyUsage(): JsonResponse
    {
        if (method_exists($this->llmClient, 'getKeyUsage')) {
            $usage = $this->llmClient->getKeyUsage();
            return response()->json($usage);
        }

        return response()->json(['error' => 'Key usage not available'], 501);
    }

    public function rotateKeys(): JsonResponse
    {
        if (method_exists($this->llmClient, 'forceKeyRotation')) {
            $result = $this->llmClient->forceKeyRotation();
            return response()->json($result);
        }

        return response()->json(['error' => 'Key rotation not available'], 501);
    }
}