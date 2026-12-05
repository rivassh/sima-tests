<?php

namespace App\Services\Integration;

/**
 * WorkflowAdapterInterface defines the contract for external workflow process synchronization.
 *
 * Implementations abstract external workflow engines (e.g., ProcessMaker V4 2026.x)
 * and provide a consistent interface for starting, updating, and querying process
 * instances. SIMA owns drafts/files/snapshots/exports; PM4 owns workflow lifecycle
 * and receives the submitted snapshot + file manifest refs only.
 *
 * @package App\Services\Integration
 */
interface WorkflowAdapterInterface
{
    /**
     * Start a new workflow process instance via PM4 engine route.
     *
     * POST /process_events/{processId}?event={startEventNodeId}
     *
     * @param string $processId PM4 process definition id
     * @param string $startEventNodeId PM4 start event node id
     * @param array<string, mixed> $process variables
     * @return array<string, mixed> ['success', 'request_id', 'status', 'response']
     */
    public function startProcess(string $processId, string $startEventNodeId, array $variables): array;

    /**
     * Get process instance (request) status.
     *
     * GET /api/1.0/requests/{requestId}
     *
     * @param string $requestId PM4 request id
     * @return array<string, mixed> ['success', 'status', 'data', 'response']
     */
    public function getProcessStatus(string $requestId): array;

    /**
     * Resolve active tasks for a request.
     *
     * GET /api/1.0/tasks?process_request_id={requestId}
     *
     * @param string $requestId PM4 request id
     * @return array<string, mixed> ['success', 'tasks', 'response']
     */
    public function getActiveTasks(string $requestId): array;

    /**
     * Get a single task.
     *
     * GET /api/1.0/tasks/{taskId}
     *
     * @param string $taskId PM4 task id
     * @return array<string, mixed> ['success', 'task', 'response']
     */
    public function getTask(string $taskId): array;

    /**
     * Update process instance (request) variables.
     *
     * PUT /api/1.0/requests/{requestId}/variables
     *
     * @param string $requestId PM4 request id
     * @param array<string, mixed> $variables Variables to update
     * @return array<string, mixed> ['success', 'response']
     */
    public function updateVariables(string $requestId, array $variables): array;

    /**
     * Complete a task in the process instance.
     *
     * PUT /api/1.0/tasks/{taskId} body {status: 'COMPLETED', data: [...]}
     *
     * @param string $taskId PM4 task id
     * @param array<string, mixed> $data Form submission data / manifest refs
     * @return array<string, mixed> ['success', 'response']
     */
    public function completeTask(string $taskId, array $data): array;

    /**
     * Get request files/attachments.
     *
     * GET /api/1.0/requests/{requestId}/files
     *
     * @param string $requestId PM4 request id
     * @return array<string, mixed> ['success', 'files', 'response']
     */
    public function getRequestFiles(string $requestId): array;

    /**
     * Sync workflow state with local records.
     *
     * @param array<string, mixed> $options Sync options (e.g., since timestamp)
     * @return array<string, mixed> Sync result summary
     */
    public function syncState(array $options = []): array;
}
