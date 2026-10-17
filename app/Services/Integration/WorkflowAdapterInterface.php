<?php

namespace App\Services\Integration;

/**
 * WorkflowAdapterInterface defines the contract for external workflow process synchronization.
 *
 * Implementations should abstract external workflow engines (e.g., ProcessMaker V4)
 * and provide a consistent interface for starting, updating, and querying process instances.
 *
 * @package App\Services\Integration
 */
interface WorkflowAdapterInterface
{
    /**
     * Start a new workflow process instance.
     *
     * @param array<string, mixed> $processData Process definition and variables
     * @return array<string, mixed> Process instance information
     */
    public function startProcess(array $processData): array;

    /**
     * Get process instance status.
     *
     * @param string $processInstanceId External process instance identifier
     * @return array<string, mixed> Status information
     */
    public function getProcessStatus(string $processInstanceId): array;

    /**
     * Update process instance variables.
     *
     * @param string $processInstanceId External process instance identifier
     * @param array<string, mixed> $variables Variables to update
     * @return array<string, mixed> Update result
     */
    public function updateVariables(string $processInstanceId, array $variables): array;

    /**
     * Complete a task in the process instance.
     *
     * @param string $taskId External task identifier
     * @param array<string, mixed> $formData Form submission data
     * @return array<string, mixed> Completion result
     */
    public function completeTask(string $taskId, array $formData): array;

    /**
     * Sync workflow state with local records.
     *
     * @param array<string, mixed> $options Sync options (e.g., since timestamp)
     * @return array<string, mixed> Sync result summary
     */
    public function syncState(array $options = []): array;
}