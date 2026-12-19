<?php

namespace App\Modules\HR\Services;

use App\Services\Integration\WorkflowAdapterInterface;

class FargostarCaseService
{
    public function __construct(
        protected WorkflowAdapterInterface $workflow
    ) {}

    public function listCases(string $bucket, ?int $userId = null): array
    {
        $type = match ($bucket) {
            'drafts' => 'started_me',
            'sent' => 'completed',
            'inbox' => 'in_progress',
            default => 'started_me',
        };

        $result = $this->workflow->syncState(['type' => $type, 'per_page' => 100]);

        if (! ($result['success'] ?? false)) {
            return [
                'success' => false,
                'error' => $result['error'] ?? 'ProcessMaker unavailable.',
                'data' => [],
            ];
        }

        $processIds = collect(config('processmaker.process_ids', []))
            ->filter(fn (array $config, string $key) => str_starts_with($key, 'fargostar_'))
            ->map(fn (array $config) => $config['process_id'] ?? null)
            ->filter()
            ->values()
            ->all();

        $processLabels = collect(config('processmaker.process_ids', []))
            ->filter(fn (array $config, string $key) => str_starts_with($key, 'fargostar_'))
            ->mapWithKeys(fn (array $config, string $key) => [$config['process_id'] ?? $key => $config['label'] ?? $key])
            ->all();

        $requests = $result['requests'] ?? [];
        $cases = [];

        foreach ($requests as $request) {
            $requestProcessId = $request['process_id'] ?? $request['processId'] ?? null;

            if ($processIds !== [] && $requestProcessId !== null && ! in_array($requestProcessId, $processIds, true)) {
                continue;
            }

            $data = $request['data'] ?? [];
            $requestUserId = $data['user_id'] ?? $data['initiated_by'] ?? null;

            if ($bucket === 'inbox' && $userId !== null && $requestUserId !== null && (int) $requestUserId !== $userId) {
                continue;
            }

            if (in_array($bucket, ['drafts', 'sent'], true) && $userId !== null && $requestUserId !== null && (int) $requestUserId !== $userId) {
                continue;
            }

            $processId = $requestProcessId ?? 'fargostar_case';
            $cases[] = [
                'CaseNumber' => $request['id'] ?? null,
                'Process' => $processLabels[$processId] ?? 'فراگستر',
                'Activity' => $request['current_task'] ?? $request['task'] ?? ($request['status'] ?? ''),
                'TaskState' => strtoupper((string) ($request['status'] ?? 'DRAFT')),
                'CurrentUser' => $data['user_name'] ?? null,
                'CreateDateTime' => $request['created_at'] ?? $request['createdAt'] ?? null,
                'SentDateTime' => $request['completed_at'] ?? $request['sent_at'] ?? null,
                'ReceivedDateTime' => $request['updated_at'] ?? null,
                'CaseId' => $request['id'] ?? null,
                'AppUid' => $request['id'] ?? null,
                'IsUnread' => (bool) ($request['is_unread'] ?? false),
                'CaseExtraInfo' => '',
            ];
        }

        return [
            'success' => true,
            'data' => $cases,
            'total' => count($cases),
        ];
    }
}
