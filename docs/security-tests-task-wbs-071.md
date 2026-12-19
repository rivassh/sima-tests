# task-wbs-071 — Security tests for actions, forms, data

Date: 2026-12-15 · Worktree: `/home/hamid/multiagent2/projects/sima`
Dependency: task-wbs-070 (E2E) — still `TODO`/unassigned in
`/home/hamid/multiagent2/state/sima/tasks.json` at run time (no lease, no
board activity). These tests are runtime-independent (sqlite in-memory
PHPUnit), so they were run without waiting; browser-level confirmation
still belongs to 070.

## Deliverables (initial: tests only; fix pass below changed app code)

- `tests/Feature/Security/SecurityActionsFormsDataTest.php` — auth, authorization, CSRF, form/input validation, injection, file upload (29 tests)
- `tests/Unit/Chat/WidgetUrlSecurityTest.php` — widget `action`/`target` URL schemes + frontend link rendering (9 tests)

Run:

```
php vendor/bin/phpunit tests/Unit/Chat/WidgetUrlSecurityTest.php tests/Feature/Security/SecurityActionsFormsDataTest.php
```

Result (initial run): **38 tests, 71 assertions — 27 passed, 11 failed, 0 errors.**
Every failure encoded the expected-secure behaviour and was a confirmed
finding below (verified by the failing test, not just code reading).
Neighbouring suites (BaseWidgets, CanonicalUiSchema, GuardrailSettingsPage,
CandidateKanbanSearch) still pass 32/32.

## Fix pass (task-wbs-071 fixes, 2026-12-15)

Scoped fixes applied; re-run: **34 passed / 4 failed / 0 errors (73 assertions)**,
regression bundle (BaseWidgets, CanonicalUiSchema, GenerativeUi, Guardrail,
KanbanSearch, ChatUrlPage) 37/37 pass.

- FIXED audit auth: `routes/ui/api.php:154` audit group now behind
  `ApiAuthMiddleware` (guests get 401).
- FIXED widget schemes (backend): `CanonicalUiSchema::validate()` rejects
  `javascript:`/`data:`/`vbscript:` in `props.action` and `actions[].target`
  (control-stripped probe); `FormWidget` render now throws on such actions.
- FIXED widget schemes (frontend): `renderLinksBlock()` in
  `chat.blade.php` scheme-guards hrefs (falls back to plain `<span>`) and
  percent-encodes `"` before interpolation.
- Still failing (out of scoped fix list, unchanged): escalation/grant
  privesc, unauthenticated v2 chat collections, `.php`/`.html` form uploads.

## Findings (failing tests)

### HIGH — privilege escalation via `POST /api/v1/escalation/grant`
`EscalationController::grant()` has no `authorize()` call and the route
group carries only `ApiAuthMiddleware` (any authenticated user). A
non-admin granted themselves `admin.*` permission: expected 403, got 201
(and a `rbac_permissions` row). Same shape on `revoke`.
Fix direction: gate with `admin.configure` (as RBAC controllers do) or the
`role:admin` middleware.

### HIGH/MED — unauthenticated audit log exposure [FIXED]
`GET /api/v1/audit/logs` and `GET /api/v1/audit/stats` sat in a bare
`Route::prefix('audit')` group with no auth middleware: expected 401, got
200 for guests. Fix: `ApiAuthMiddleware` added to the group
(`routes/ui/api.php:154`); guests now get 401.

### MED — unauthenticated v2 chat API
`GET /api/v2/chat/collections` expected 401, got 200. The whole v2 group
(`chat/completions`, `chat/query`, `chat/collections`) carries only
`throttle:*` — inconsistent with v1, where the same endpoints require
`auth:sanctum`. Route inspection shows completions/query are likewise
guest-reachable (LLM cost + data exposure).

### MED — widget/link URL schemes unchecked (XSS surface) [FIXED]
- `CanonicalUiSchema::validate()` ignored `props.action` and
  `actions[].target` schemes: `javascript:` and `data:text/html` actions
  and a `javascript:` action target validated clean; `FormWidget`
  rendered a `javascript:alert(1)` action without error. Fixed with
  fail-closed scheme detection in `validate()`
  (`CanonicalUiSchema.php` `isDangerousUrl()`); widgets now throw.
- `renderLinksBlock()` in `resources/views/chat.blade.php`
  interpolated `<a href="${url}">` where `url` was only HTML-escaped
  (`escapeHtml` via textContent does not escape quotes) with no scheme
  allowlist — a tool/LLM-controlled `final_answer.links` entry such
  as `javascript:alert(1)` or `x" onclick="…` produced a clickable XSS
  link when generative UI was enabled. Fixed: scheme guard falls back
  to plain text, `"` is percent-encoded (`safeUrl`).

### MED — form file upload accepts executable/active content
`POST /api/v1/my-forms/{id}/files` validates only `file|max:10240`:
`.php` and `.html` uploads return 201 (stored via
`FormSubmissionService::uploadFile` on the `local` disk with the original
filename — mitigant: non-public disk). Same pattern on document upload
(`max:20480`). Fix: mime/extension allowlist (`mimes:pdf,jpg,png,…`).

## Low / observations (code inspection, no failing test)

- `SecurityHeadersMiddleware` (CSP `default-src 'self'`, nosniff,
  `X-Frame-Options: DENY`) is aliased in `bootstrap/app.php` but attached
  to no group/route — responses carry none of these headers.
- Browser-style (non-JSON) unauthenticated POST to a sanctum route 500s
  with `Route [login] not defined`; JSON clients correctly get 401.
- `hr.kanban_auth_bypass` (default false, `config/hr.php`) opens candidate/
  job APIs and kanban pages to guests when enabled — dev-only footgun,
  ensure it stays off outside local inspection.
- Guest conversation creation (`POST /api/v1/chat/conversations`) is
  intentionally public + throttled; history reads require auth. OK.

## Passing coverage (27 tests)

- Auth (401 for guests): candidates list/search, departments list+create
  (nothing persisted), RBAC roles, profile, chat stats, v2 covered above,
  form file upload; candidate profile page redirects non-admins to /chat.
- Authorization: non-admin 403 on RBAC roles + admin guardrails page;
  guests redirected from `/`, `/profile`, `/admin/guardrails`; admin 200.
- CSRF: `VerifyCsrfToken::tokensMatch` rejects forged/missing tokens and
  accepts the session token; state-changing admin routes sit in the `web`
  group carrying `PreventRequestForgery`. (HTTP-level 419 can't be tested
  in PHPUnit — the framework bypasses CSRF under `runningUnitTests()`.)
- User input/forms: valid department 201; negative budget 422; injected/
  nonexistent `parent_id` 422; overlong name 422; forged primary key
  ignored; `<script>` name stored but returned only as JSON.
- Injection: department `type` filter `' OR '1'='1` matches 0 rows;
  candidate search SQL-fallback with the same payload returns total 0.
- Upload: oversized file (11 MB > 10240 KB) rejected 422.
- Widgets (positive): internal/`https:` actions validate; frontend escapes
  widget title/action; external links get `noopener noreferrer`; markdown
  passes through `DOMPurify.sanitize`.

Custom API validation envelope note: errors arrive as
`{error, messages:{field:[…]}}` (per `bootstrap/app.php`), not Laravel's
default `errors` key — tests assert against `messages.*`.
