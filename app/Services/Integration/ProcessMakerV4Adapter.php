<?php

namespace App\Services\Integration;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessMakerV4Adapter implements WorkflowAdapterInterface
{
    protected string $baseUrl;
    protected string $accessToken;
    protected string $workspace;

    public function __construct(string $baseUrl, string $accessToken, string $workspace = 'workflow')
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->accessToken = $accessToken;
        $this->workspace = $workspace;
    }

    public function startProcess(array $processData): array
    {
        $processId = $processData['process_id'] ?? '';
        $variables = $processData['variables'] ?? [];

        $response = Http::withToken($this->accessToken)
            ->post("{$this->baseUrl}/api/1.0/{$this->workspace}/cases", [
                'process' => $processId,
                'variables' => $variables,
            ]);

        if ($response->successful()) {
            $data = $response->json();
            return [
                'success' => true,
                'process_instance_id' => $data['response']['case']['@application'] ?? null,
                'process_id' => $processId,
                'response' => $data,
            ];
        }

        Log::error('ProcessMaker start process failed', [
            'status' => $response->status(),
            'body' => $response->body(),
            'process_id' => $processId,
        ]);

        return [
            'success' => false,
            'error' => 'Failed to start process',
            'status' => $response->status(),
        ];
    }

    public function getProcessStatus(string $processInstanceId): array
    {
        $response = Http::withToken($this->accessToken)
            ->get("{$this->baseUrl}/api/1.0/{$this->workspace}/cases/{$processInstanceId}");

        if ($response->successful()) {
            $data = $response->json();
            return [
                'success' => true,
                'status' => $data['response']['case']['@status'] ?? 'unknown',
                'current_task' => $data['response']['case']['@current_task'] ?? null,
                'response' => $data,
            ];
        }

        Log::error('ProcessMaker get process status failed', [
            'status' => $response->status(),
            'body' => $response->body(),
            'process_instance_id' => $processInstanceId,
        ]);

        return [
            'success' => false,
            'error' => 'Failed to get process status',
            'status' => $response->status(),
        ];
    }

    public function updateVariables(string $processInstanceId, array $variables): array
    {
        $response = Http::withToken($this->accessToken)
            ->put("{$this->baseUrl}/api/1.0/{$this->workspace}/cases/{$processInstanceId}/variables", [
                'variables' => $variables,
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'message' => 'Variables updated successfully',
                'response' => $response->json(),
            ];
        }

        Log::error('ProcessMaker update variables failed', [
            'status' => $response->status(),
            'body' => $response->body(),
            'process_instance_id' => $processInstanceId,
        ]);

        return [
            'success' => false,
            'error' => 'Failed to update variables',
            'status' => $response->status(),
        ];
    }

    public function completeTask(string $taskId, array $formData): array
    {
        $response = Http::withToken($this->accessToken)
            ->post("{$this->baseUrl}/api/1.0/{$this->workspace}/cases/{$taskId}/execute", [
                'del_index' => 1, // First delegation index
                'variables' => $formData,
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'message' => 'Task completed successfully',
                'response' => $response->json(),
            ];
        }

        Log::error('ProcessMaker complete task failed', [
            'status' => $response->status(),
            'body' => $response->body(),
            'task_id' => $taskId,
        ]);

        return [
            'success' => false,
            'error' => 'Failed to complete task',
            'status' => $response->status(),
        ];
    }

    public function syncState(array $options = []): array
    {
        $since = $options['since'] ?? null;

        $params = [];
        if ($since) {
            $params['filter'] = ['updated_date' => ['gte' => $since]];
        }

        $response = Http::withToken($this->accessToken)
            ->get("{$this->baseUrl}/api/1.0/{$this->workspace}/cases", [
                'filter' => json_encode($params ?? []),
            ]);

        if ($response->successful()) {
            $data = $response->json();
            return [
                'success' => true,
                'count' => count($data['response'] ?? []),
                'cases' => $data['response'] ?? [],
                'synced_at' => now()->toISOString(),
            ];
        }

        Log::error('ProcessMaker sync state failed', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return [
            'success' => false,
            'error' => 'Failed to sync state',
            'status' => $response->status(),
        ];
    }
}
