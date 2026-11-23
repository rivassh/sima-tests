# ProcessMaker-First "Send Completion Link" on Personnel File

## Overview

When HR opens `/hr/personnel-file/{userId}` and clicks **"ارسال لینک تکمیل فرم"** (Send Completion Link), SIMA starts a ProcessMaker 4 (PM4) process instance and returns a PM4 web-entry link. The employee opens that link in PM4's native UI to fill the form.

**Key principle:** PM4 owns processes and forms. SIMA only renders the frontend via PM4 APIs (screenbuilder pattern). SIMA does **not** own form assignments for this feature.

---

## Architecture

```
┌─────────────────┐     ┌──────────────────────────┐     ┌─────────────────┐
│   HR User       │     │      SIMA (Laravel)      │     │  ProcessMaker 4 │
│  (personnel-file│────▶│  FormAssignmentController │────▶│  Process Modeler│
│   page UI)      │     │  - start() method          │     │  - BPMN process │
└─────────────────┘     │  - WorkflowAdapterInterface│     │  - Start Event  │
                        │  - startProcess()          │     │  - User Tasks   │
                        │  - builds web-entry link   │     │  - Forms        │
                        └──────────────────────────┘     └─────────────────┘
                                   │
                                   ▼
                        ┌──────────────────────────┐
                        │   Log: completion_link   │
                        │   (storage/logs/*.log)   │
                        └──────────────────────────┘
```

---

## Endpoints

| Method | Path | Description | Auth |
|--------|------|-------------|------|
| `POST` | `/api/v1/hr/processes/{processId}/start` | Start a PM4 process instance and return web-entry link | Session + CSRF |
| `GET` (deprecated, commented) | `/api/v1/hr/form-assignments/{id}/send` | Old SIMA-owned send feature — kept commented for backward compatibility | — |

**Request body:** `{}` (empty — user context comes from session)

**Response:**
```json
{
  "message": "درخواست در فرآیندмеکر ایجاد شد.",
  "link": "http://v4php8-latest-nginx-1/requests/<request_id>",
  "request_id": "<pm4-request-id>"
}
```

---

## Environment Configuration

### `.env` (SIMA)

```env
# ProcessMaker V4 integration
PROCESSMAKER_BASE_URL=http://v4php8-latest-nginx-1
PROCESSMAKER_TOKEN=<passport-personal-access-token-from-pm4>
PROCESSMAKER_ENABLED=true
PROCESSMAKER_TIMEOUT=15
PROCESSMAKER_CONNECT_TIMEOUT=5
PROCESSMAKER_WEB_ENTRY_URL={base_url}/requests/{requestId}

# Req1 — HRIS Employee Info
PROCESSMAKER_REQ1_PROCESS_ID=1
PROCESSMAKER_REQ1_START_EVENT_NODE_ID=start_req1

# Req2 — Personnel File Completion
PROCESSMAKER_REQ2_PROCESS_ID=2
PROCESSMAKER_REQ2_START_EVENT_NODE_ID=start_req2
```

> **Important:** `PROCESSMAKER_BASE_URL` must be reachable from the `sima-app-dev` container. If PM4 runs in a separate Docker Compose project, attach `sima-app` to the PM4 network (see Network Setup below).

### `config/processmaker.php`

```php
'process_ids' => [
    'req1' => [
        'process_id' => env('PROCESSMAKER_REQ1_PROCESS_ID'),
        'start_event_node_id' => env('PROCESSMAKER_REQ1_START_EVENT_NODE_ID'),
        'label' => 'درخواست اطلاعات کارمندی HRIS',
    ],
    'req2' => [
        'process_id' => env('PROCESSMAKER_REQ2_START_EVENT_NODE_ID'),
        'start_event_node_id' => env('PROCESSMAKER_REQ2_START_EVENT_NODE_ID'),
        'label' => 'درخواست تکمیل پرونده پرسنلی',
    ],
],
```

---

## ProcessMaker Process Design (to create in PM4 Modeler)

Two processes must exist in PM4 before this feature works:

### Process `req2` — "درخواست تکمیل پرونده پرسنلی" (Personnel File Completion)

| Element | Type | Element ID | Description |
|---------|------|------------|-------------|
| Start | startEvent | `start_req2` | Process initiation |
| Employee form | userTask | `task_req2_employee` | User fills personnel info + uploads docs |
| HR review gateway | exclusiveGateway | `gw_req2_hr_review` | Route to HR review or complete |
| HR review | userTask | `task_req2_hr_review` | HR reviews submitted data |
| End | endEvent | `end_req2` | Process complete |

### Process `req1` — "درخواست اطلاعات کارمندی HRIS" (HRIS Employee Info)

| Element | Type | Element ID | Description |
|---------|------|------------|-------------|
| Start | startEvent | `start_req1` | Process initiation |
| Employee form | userTask | `task_req1_employee` | User fills editable HRIS fields |
| HR review | userTask | `task_req1_hr_review` | HR reviews sheets 8-15 |
| End | endEvent | `end_req1` | Process complete |

**Variables SIMA sends on `startProcess()`:**
- `user_id`, `user_name`, `user_email`, `process_type` (`req1`/`req2`), `initiated_at`, `initiated_by`

---

## Network Setup (Docker)

SIMA and PM4 run in separate Docker Compose projects. To allow SIMA to reach PM4:

1. Add PM4 network as external in `docker-compose.dev.yml`:

```yaml
networks:
  sima-dev:
    driver: bridge
  v4php8-latest_default:
    external: true
```

2. Add to `sima-app` service:

```yaml
networks:
  - sima-dev
  - v4php8-latest_default
extra_hosts:
  - "v4php8-latest-nginx-1:10.1.14.95"
```

3. Connect running container (if not recreating):

```bash
docker network connect v4php8-latest_default sima-app-dev
```

---

## Code Changes

### Files Modified

| File | Change |
|------|--------|
| `app/Modules/HR/Http/Controllers/API/FormAssignmentController.php` | Deprecated `send()` commented out; new `start()` method added; `WorkflowAdapterInterface` injected |
| `routes/ui/api.php` | `form-assignments/{id}/send` commented; `processes/{processId}/start` route added |
| `config/processmaker.php` | `process_ids` restructured to per-process objects with `process_id`, `start_event_node_id`, `label` |
| `resources/views/hr/personnel-file.blade.php` | Dropdown populated from `config('processmaker.process_ids')`; calls new start endpoint |
| `.env` | PM4 process IDs, start event nodes, base URL, web entry URL added |
| `docker-compose.dev.yml` | PM4 network attached to `sima-app` |
| `app/Services/Integration/ProcessMakerV4Adapter.php` | `startProcess()` fixed to use `GET /process_events/{id}` (PM4 contract) |
| `CHANGELOG.md` | Entry updated to reflect ProcessMaker-first design |

### Controller: `start()` Method Flow

1. Validate `processId` against `config('processmaker.process_ids')` keys
2. Get `process_id` and `start_event_node_id` from config
3. Call `$this->workflow->startProcess($processId, $startEventNodeId, $variables)`
4. On success, build web-entry link from `config('processmaker.web_entry_url')`
5. Log `completion_link` via `Log::info`
6. Return link + `request_id`

---

## Testing

### Run HR Test Suite

```bash
docker exec sima-app-dev php artisan test tests/Feature/HR/PersonnelFileTest.php \
  tests/Feature/HR/ProcessFlowTest.php \
  tests/Feature/HR/SendAssignmentEmailsTest.php \
  tests/Feature/HR/MyRequestsTest.php
```

Expected: 35 passed, 0 failed.

### Manual Browser Test

1. Log in as admin/HR at `http://localhost:8016/hr/login`
2. Open `http://localhost:8016/hr/personnel-file/{userId}`
3. Select a process from the dropdown (درخواست اطلاعات کارمندی HRIS or درخواست تکمیل پرونده پرسنلی)
4. Click **"ارسال لینک تکمیل"**
5. Verify the web-entry link appears and is clickable
6. Check `storage/logs/laravel.log` for `FormAssignment: completion link sent (PM4)` with `completion_link` key

### cURL Test (with auth cookies)

```bash
curl -X POST "http://localhost:8016/api/v1/hr/processes/req2/start" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "X-CSRF-TOKEN: <token>" \
  -b "laravel_session=<session>; XSRF-TOKEN=<xsrf>" \
  --data-raw '{}'
```

---

## Troubleshooting

| Symptom | Cause | Resolution |
|---------|-------|------------|
| 404 on route | Route prefix conflict | Route must be `processes/{processId}/start` (not `hr/processes/...`) because route group already has `hr` prefix |
| 502 Bad Gateway | PM4 unreachable or token invalid | Check `PROCESSMAKER_BASE_URL`, `PROCESSMAKER_TOKEN`; verify SIMA→PM4 network connectivity |
| 405 Method Not Allowed | Wrong HTTP method on PM4 | PM4 expects `GET /process_events/{id}?event={nodeId}`, not POST |
| Empty dropdown | No process IDs configured | Verify `PROCESSMAKER_REQ1_PROCESS_ID`/`REQ2_PROCESS_ID` in `.env` |
| Link not in logs | `MAIL_MAILER` or logging config | Check `storage/logs/laravel.log` for `completion_link` key |

---

## Rollback

Deprecated code is **commented, not deleted**. To revert:

1. Uncomment `Route::post('form-assignments/{id}/send', ...)` in `routes/ui/api.php`
2. Uncomment `send()` method in `FormAssignmentController.php`
3. Remove `start()` method
4. Revert Blade JS to use `GET /api/v1/form-assignments` dropdown

No local data is mutated by the new feature, so rollback is safe.

---

## Validation Checklist

- [ ] `config/processmaker.php` has per-process `process_ids` with `process_id`, `start_event_node_id`, `label`
- [ ] `FormAssignmentController` has deprecated `send()` commented + new `start()` method
- [ ] `routes/ui/api.php` has deprecated route commented + new `processes/{processId}/start`
- [ ] `personnel-file.blade.php` dropdown populated from `config('processmaker.process_ids')`
- [ ] New endpoint calls `startProcess()` and returns web-entry link
- [ ] `Log::info` includes `completion_link` key
- [ ] Pint passes on all changed PHP files
- [ ] All HR test suites pass (35 tests)
- [ ] CHANGELOG entry updated
