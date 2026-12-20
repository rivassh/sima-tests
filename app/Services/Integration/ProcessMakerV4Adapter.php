<?php

namespace App\Services\Integration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ProcessMaker V4 (2026.x) implementation of WorkflowAdapterInterface.
 *
 * Contract (verified against the bundled ProcessMaker 4 source):
 *  - startProcess:  POST {base}/api/1.0/process_events/{processId}?event={nodeId}
 *                   body = variables map directly.
 *  - getProcessStatus: GET {base}/api/1.0/requests/{requestId}
 *  - getActiveTasks:   GET {base}/api/1.0/tasks?process_request_id={requestId}
 *  - getTask:          GET {base}/api/1.0/tasks/{taskId}
 *  - updateVariables:  PUT {base}/api/1.0/requests/{requestId} body {data: {...}}
 *  - completeTask:     PUT {base}/api/1.0/tasks/{taskId} body {status: COMPLETED, data: {...}}
 *  - getRequestFiles:  GET {base}/api/1.0/requests/{requestId}/files
 *  - syncState:        GET {base}/api/1.0/requests (PMQL filter / type options)
 *
 * Every method returns a normalized array with at least a 'success' key so the
 * caller (FormSubmissionService) can branch without knowing the wire format.
 * Failures are logged (no secrets) and returned — they never bubble up as
 * exceptions, keeping SIMA's local writes authoritative and retries idempotent.
 */
class ProcessMakerV4Adapter implements WorkflowAdapterInterface
{
    protected string $baseUrl;

    protected ?string $token;

    protected int $timeout;

    protected int $connectTimeout;

    /**
     * @var array{times: int, sleep: int}
     */
    protected array $retry;

    public function __construct(
        string $baseUrl,
        ?string $token = null,
        int $timeout = 15,
        int $connectTimeout = 5,
        array $retry = ['times' => 3, 'sleep' => 1000],
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->token = $token;
        $this->timeout = $timeout;
        $this->connectTimeout = $connectTimeout;
        $this->retry = $retry;
    }

    public function startProcess(string $processId, string $startEventNodeId, array $variables): array
    {
        // PM4 v4 does not expose a REST API endpoint to start/create a new
        // process instance. Process instances can only be started through the
        // PM4 web UI (session-based auth) or via direct database insertion.
        // This method is kept for interface compliance but will always return
        // a not-implemented result for PM4 v4.
        Log::warning('ProcessMaker startProcess not supported via REST API in PM4 v4', [
            'action' => 'start_process',
            'process_id' => $processId,
            'start_event_node_id' => $startEventNodeId,
        ]);

        return [
            'success' => false,
            'error' => 'ProcessMaker v4 does not support starting processes via REST API. Use the PM4 web UI to start a case.',
            'status' => null,
            'response' => null,
        ];
    }

    public function getProcessStatus(string $requestId): array
    {
        return $this->send(
            'GET',
            "/api/1.0/requests/{$requestId}",
            [],
            null,
            function (Response $response): array {
                $request = $response->json('data', []);

                return [
                    'success' => true,
                    'status' => $request['status'] ?? 'unknown',
                    'data' => $request['data'] ?? [],
                    'response' => $response->json(),
                ];
            },
            'get_process_status',
            ['request_id' => $requestId],
        );
    }

    public function getActiveTasks(string $requestId): array
    {
        return $this->send(
            'GET',
            '/api/1.0/tasks',
            ['process_request_id' => $requestId, 'per_page' => 100],
            null,
            function (Response $response): array {
                return [
                    'success' => true,
                    'tasks' => $response->json('data', []),
                    'meta' => $response->json('meta', []),
                    'response' => $response->json(),
                ];
            },
            'get_active_tasks',
            ['request_id' => $requestId],
        );
    }

    public function getTask(string $taskId): array
    {
        return $this->send(
            'GET',
            "/api/1.0/tasks/{$taskId}",
            [],
            null,
            function (Response $response): array {
                return [
                    'success' => true,
                    'task' => $response->json('data', []),
                    'response' => $response->json(),
                ];
            },
            'get_task',
            ['task_id' => $taskId],
        );
    }

    public function updateVariables(string $requestId, array $variables): array
    {
        return $this->send(
            'PUT',
            "/api/1.0/requests/{$requestId}",
            [],
            ['data' => $variables],
            fn (Response $response): array => [
                'success' => true,
                'response' => $response->json() ?? [],
            ],
            'update_variables',
            ['request_id' => $requestId],
        );
    }

    public function completeTask(string $taskId, array $data): array
    {
        return $this->send(
            'PUT',
            "/api/1.0/tasks/{$taskId}",
            [],
            ['status' => 'COMPLETED', 'data' => $data],
            function (Response $response): array {
                return [
                    'success' => true,
                    'task' => $response->json('data', []),
                    'response' => $response->json(),
                ];
            },
            'complete_task',
            ['task_id' => $taskId],
        );
    }

    public function getRequestFiles(string $requestId): array
    {
        return $this->send(
            'GET',
            "/api/1.0/requests/{$requestId}/files",
            [],
            null,
            function (Response $response): array {
                return [
                    'success' => true,
                    'files' => $response->json('data', []),
                    'response' => $response->json(),
                ];
            },
            'get_request_files',
            ['request_id' => $requestId],
        );
    }

    /**
     * List process requests (PM4 "cases") for state synchronization.
     *
     * Supported options:
     *  - type:   'started_me' | 'in_progress' | 'completed' (PM4 native filters)
     *  - filter: raw PMQL string passed through to the API
     *  - since:  ISO-8601 datetime — combined into PMQL updated_date filter
     *  - per_page: page size (default 100)
     */
    public function syncState(array $options = []): array
    {
        $params = ['per_page' => $options['per_page'] ?? 100];

        if (! empty($options['type'])) {
            $params['type'] = $options['type'];
        }

        $filter = $options['filter'] ?? null;
        if (! empty($options['since'])) {
            $clause = 'updated_date >= "'.$options['since'].'"';
            $filter = $filter ? "({$filter}) and {$clause}" : $clause;
        }
        if ($filter) {
            $params['filter'] = $filter;
        }

        return $this->send(
            'GET',
            '/api/1.0/requests',
            $params,
            null,
            function (Response $response): array {
                $requests = $response->json('data', []);

                return [
                    'success' => true,
                    'count' => is_array($requests) ? count($requests) : 0,
                    'requests' => $requests,
                    'meta' => $response->json('meta', []),
                    'synced_at' => now()->toISOString(),
                    'response' => $response->json(),
                ];
            },
            'sync_state',
            ['options' => $options],
        );
    }

    /**
     * Execute an API call and normalize the outcome.
     *
     * @param  array<string, string>  $query
     * @param  array<string, mixed>|null  $body
     * @param  callable(Response): array<string, mixed>  $onSuccess
     * @param  array<string, mixed>  $context  Extra context for failure logs
     * @return array<string, mixed>
     */
    protected function send(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?callable $onSuccess = null,
        string $action = 'request',
        array $context = [],
    ): array {
        if (empty($this->token)) {
            Log::error('ProcessMaker request skipped: token not configured', ['action' => $action]);

            return [
                'success' => false,
                'error' => 'ProcessMaker token is not configured.',
                'status' => null,
                'response' => null,
            ];
        }

        try {
            $request = Http::withToken($this->token)
                ->baseUrl($this->baseUrl)
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->retry(max(1, (int) ($this->retry['times'] ?? 1)), (int) ($this->retry['sleep'] ?? 1000), throw: false)
                ->acceptJson();

            $response = match ($method) {
                'GET' => $request->get($this->url($path, $query)),
                'POST' => $request->post($this->url($path, $query), $body ?? []),
                'PUT' => $request->put($this->url($path, $query), $body ?? []),
                'DELETE' => $request->delete($this->url($path, $query)),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };
        } catch (ConnectionException $e) {
            Log::error('ProcessMaker request failed: connection error', array_merge($context, [
                'action' => $action,
                'message' => $e->getMessage(),
            ]));

            return [
                'success' => false,
                'error' => 'Connection to ProcessMaker failed: '.$e->getMessage(),
                'status' => null,
                'response' => null,
            ];
        }

        if (! $response->successful()) {
            Log::error('ProcessMaker request failed', array_merge($context, [
                'action' => $action,
                'status' => $response->status(),
                'body' => $response->body(),
            ]));

            return [
                'success' => false,
                'error' => 'ProcessMaker request failed with status '.$response->status().'.',
                'status' => $response->status(),
                'response' => $response->json() ?? $response->body(),
            ];
        }

        return $onSuccess ? $onSuccess($response) : [
            'success' => true,
            'response' => $response->json() ?? [],
        ];
    }

    /**
     * Build a URL from a path and query parameters, skipping null values.
     *
     * @param  array<string, string>  $query
     */
    protected function url(string $path, array $query = []): string
    {
        $query = array_filter($query, fn ($value) => $value !== null && $value !== '');

        return empty($query) ? $path : $path.'?'.http_build_query($query);
    }
}
