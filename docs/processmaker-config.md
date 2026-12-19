# ProcessMaker V4 Configuration Guide

## Overview

SIMA integrates with ProcessMaker V4 (2026.x) for workflow lifecycle management. SIMA owns drafts, files, snapshots, and exports; ProcessMaker owns the workflow lifecycle and receives submitted snapshots + file manifest references only.

## Required Environment Variables

All configuration is driven via environment variables read by `config/processmaker.php`. The client must provide credentials for production use.

### Core Connection Settings

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `PROCESSMAKER_BASE_URL` | ✅ Yes | *(none — must be set per environment)* | Base URL of ProcessMaker V4 API. Stage (10.1.170.43): `http://10.1.170.43:<PM_PORT>`; compose: `http://processmaker-app:80` |
| `PROCESSMAKER_TOKEN` | ✅ Yes | *(none)* | Bearer token for API authentication. **Must be provided by client.** |

### Request Behavior

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `PROCESSMAKER_TIMEOUT` | No | `15` | HTTP request timeout in seconds |
| `PROCESSMAKER_CONNECT_TIMEOUT` | No | `5` | Connection timeout in seconds |
| `PROCESSMAKER_RETRY_TIMES` | No | `3` | Number of retry attempts on transient failures |
| `PROCESSMAKER_RETRY_SLEEP` | No | `1000` | Delay between retries in milliseconds |

### Process Definitions (Client-Provided)

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `PROCESSMAKER_REQ1_PROCESS_ID` | ✅ Yes | *(none)* | Process definition ID for **HRIS Employee Info Request** (req1) |
| `PROCESSMAKER_REQ1_START_EVENT_NODE_ID` | ✅ Yes | *(none)* | Start event node ID for req1 process |
| `PROCESSMAKER_REQ2_PROCESS_ID` | ✅ Yes | *(none)* | Process definition ID for **Personnel File Completion** (req2) |
| `PROCESSMAKER_REQ2_START_EVENT_NODE_ID` | ✅ Yes | *(none)* | Start event node ID for req2 process |

### User Mapping (Optional)

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `PROCESSMAKER_USER_MAP` | No | `[]` | JSON mapping of SIMA user_id → PM4 user_id. Example: `'{"1": 5, "2": 7}'` |

### Feature Flag

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `PROCESSMAKER_ENABLED` | No | `false` | Master toggle. Set to `true` after client credentials are configured. |

---

## Configuration File: `config/processmaker.php`

The config file reads all env vars and provides structured access:

```php
return [
    'base_url' => env('PROCESSMAKER_BASE_URL'),
    'token' => env('PROCESSMAKER_TOKEN'),

    'timeout' => env('PROCESSMAKER_TIMEOUT', 15),
    'connect_timeout' => env('PROCESSMAKER_CONNECT_TIMEOUT', 5),

    'retry' => [
        'times' => env('PROCESSMAKER_RETRY_TIMES', 3),
        'sleep' => env('PROCESSMAKER_RETRY_SLEEP', 1000),
    ],

    'process_ids' => [
        'req1' => [
            'process_id' => env('PROCESSMAKER_REQ1_PROCESS_ID'),
            'start_event_node_id' => env('PROCESSMAKER_REQ1_START_EVENT_NODE_ID'),
            'label' => 'درخواست اطلاعات کارمندی HRIS',
        ],
        'req2' => [
            'process_id' => env('PROCESSMAKER_REQ2_PROCESS_ID'),
            'start_event_node_id' => env('PROCESSMAKER_REQ2_START_EVENT_NODE_ID'),
            'label' => 'درخواست تکمیل پرونده پرسنلی',
        ],
    ],

    'user_map' => (array) (json_decode((string) env('PROCESSMAKER_USER_MAP', '[]'), true) ?: []),

    'enabled' => env('PROCESSMAKER_ENABLED', false),
];
```

---

## Service Registration

The `ProcessMakerV4Adapter` is registered as a singleton implementing `WorkflowAdapterInterface` in `AppServiceProvider::register()`:

```php
$this->app->singleton(WorkflowAdapterInterface::class, function () {
    return new ProcessMakerV4Adapter(
        (string) config('processmaker.base_url'),
        config('processmaker.token'),
        (int) config('processmaker.timeout', 15),
        (int) config('processmaker.connect_timeout', 5),
        [
            'times' => (int) config('processmaker.retry.times', 3),
            'sleep' => (int) config('processmaker.retry.sleep', 1000),
        ],
    );
});
```

---

## Adapter Methods

All methods return a normalized array with at least a `success` key. Failures are logged (no secrets) and returned — they never bubble up as exceptions.

| Method | PM4 Endpoint | Description |
|--------|--------------|-------------|
| `startProcess(processId, startEventNodeId, variables)` | `POST /api/1.0/process_events/{processId}?event={nodeId}` | Start a new workflow instance |
| `getProcessStatus(requestId)` | `GET /api/1.0/requests/{requestId}` | Get process instance status |
| `getActiveTasks(requestId)` | `GET /api/1.0/tasks?process_request_id={requestId}` | List active tasks for a request |
| `getTask(taskId)` | `GET /api/1.0/tasks/{taskId}` | Get single task details |
| `updateVariables(requestId, variables)` | `PUT /api/1.0/requests/{requestId}` | Update request variables |
| `completeTask(taskId, data)` | `PUT /api/1.0/tasks/{taskId}` | Complete a task with data |
| `getRequestFiles(requestId)` | `GET /api/1.0/requests/{requestId}/files` | Get request attachments |
| `syncState(options)` | `GET /api/1.0/requests` | Sync workflow state (PMQL filters) |

---

## Usage in SIMA

The adapter is consumed by `FormSubmissionService` (HR module) for:
1. Starting a workflow when a form is submitted
2. Polling task status
3. Completing tasks with submission data
4. Syncing state for reporting

Example:
```php
$adapter = app(WorkflowAdapterInterface::class);

if (!config('processmaker.enabled')) {
    return ['success' => false, 'error' => 'ProcessMaker integration is disabled'];
}

// Start req1 (HRIS Employee Info Request)
$start = $adapter->startProcess(
    config('processmaker.process_ids.req1.process_id'),
    config('processmaker.process_ids.req1.start_event_node_id'),
    ['employee_id' => $employeeId, 'form_data' => $formData]
);

if (!$start['success']) {
    Log::error('Failed to start PM4 process', $start);
    return $start;
}

$requestId = $start['request_id'];
// ... poll status, complete tasks, etc.
```

---

## Client Credential Provisioning Checklist

Before enabling ProcessMaker integration, the client must provide:

- [ ] `PROCESSMAKER_TOKEN` — Valid API bearer token with workflow permissions
- [ ] `PROCESSMAKER_REQ1_PROCESS_ID` — Process definition ID for HRIS Employee Info Request
- [ ] `PROCESSMAKER_REQ1_START_EVENT_NODE_ID` — Start event node ID for req1
- [ ] `PROCESSMAKER_REQ2_PROCESS_ID` — Process definition ID for Personnel File Completion
- [ ] `PROCESSMAKER_REQ2_START_EVENT_NODE_ID` — Start event node ID for req2
- [ ] `PROCESSMAKER_BASE_URL` — Confirmed reachable from SIMA server
- [ ] Network connectivity verified (SIMA server → ProcessMaker API)
- [ ] Set `PROCESSMAKER_ENABLED=true` in `.env` after verification

---

## Testing

### Unit Tests

Run ProcessMaker adapter unit tests (mocked HTTP client):
```bash
php artisan test tests/Unit/ProcessMakerV4AdapterTest.php
```

### Configuration Tests

Verify env configuration is correctly loaded:
```bash
php artisan test tests/Feature/ProcessMakerConfigTest.php
```

### Health Check

Test adapter connectivity (requires live PM4 instance):
```bash
php artisan processmaker:health-check
```

---

## Troubleshooting

### "ProcessMaker token is not configured"
- Ensure `PROCESSMAKER_TOKEN` is set in `.env` (not `.env.example`)
- Clear config cache: `php artisan config:clear`
- Verify `config('processmaker.token')` returns the token value

### "Connection to ProcessMaker failed"
- Verify `PROCESSMAKER_BASE_URL` is correct and reachable
- Check firewall/network policies between SIMA and PM4
- Check PM4 service health: `curl -I {PROCESSMAKER_BASE_URL}/api/1.0/status`

### "ProcessMaker request failed with status 401"
- Token is invalid or expired
- Regenerate token in ProcessMaker admin panel
- Verify token has workflow API permissions

### "ProcessMaker request failed with status 404"
- Process ID or Request ID is incorrect
- Verify process definitions exist in PM4
- Check `PROCESSMAKER_REQ1_PROCESS_ID` and `PROCESSMAKER_REQ2_PROCESS_ID`

### "ProcessMaker request failed with status 500"
- PM4 internal error
- Check PM4 logs for details
- Verify request payload matches PM4 schema

---

## Security Notes

- **Never commit tokens** — `PROCESSMAKER_TOKEN` must only exist in server `.env`
- Use dedicated service account tokens with minimal required permissions
- Rotate tokens periodically per security policy
- Monitor PM4 audit logs for unauthorized access attempts

---

## Related Files

| File | Purpose |
|------|---------|
| `config/processmaker.php` | Configuration structure |
| `app/Services/Integration/ProcessMakerV4Adapter.php` | Adapter implementation |
| `app/Services/Integration/WorkflowAdapterInterface.php` | Interface contract |
| `app/Providers/AppServiceProvider.php` | Service registration |
| `tests/Unit/ProcessMakerV4AdapterTest.php` | Unit tests (mocked) |
| `tests/Feature/ProcessMakerConfigTest.php` | Config verification tests |
| `.env.example` | Documented env keys |
| `.env.testing` | Deterministic test defaults |

---

*Last updated: 2026-12-16*
*Task: task-wbs-074*