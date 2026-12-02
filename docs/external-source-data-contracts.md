# External source data I/O contracts

Single reference for how data crosses the boundary between SIMA and each
external source. It complements the narrative docs
([JobVision-to-chat flow](jobvision-chat-data-flow.md),
[LinkedIn profile adapter](linkedin-profile-adapter.md)) and the
[screening SPEC](SPEC.md); it does not replace them.

Scope: the external sources reachable from this repository on `develop` —
JobVision, the LinkedIn profile adapter, ProcessMaker (planned), the LLM
adapter, Elasticsearch, and the separate analytics ETL boundary. Each section
fixes the same aspects so a new adapter can be reviewed against a checklist:

- **Authentication** — how the caller proves identity; where the secret lives.
- **Input** — request shape, format, and size/page limits.
- **Output** — the normalized contract SIMA consumes.
- **Storage** — the destination and the upsert/identity key.
- **Errors** — retry, timeout, and failure-reporting behavior.
- **Privacy** — redaction, retention, and what must never be persisted.

Secrets are never committed. Set them in the ignored local `.env` (mode
`600`) or an approved secret manager, and reference them by key name only.

## JobVision (job posts and applications)

- **Authentication**: employer bearer token. Read from the Laravel cache
  first, falling back to `JOBVISION_AUTH_TOKEN`. Rotate with
  `php artisan jobvision:set-token --from-env` (never pass the token as an
  argument). The crawler checks the JWT `exp` claim before use.
- **Input**: `GET` against the employer API (default
  `https://employerapi.jobvision.ir/api/v1.0/JobPost/GetListOfJobPosts`),
  paged, default page size 20, `statusId: -1`.
- **Output**: `JobVisionResponseNormalizer` maps provider aliases into SIMA
  fields — external post ID, title, company, city, description, skills,
  experience, employment type, mapped status (`active`/`closed`/`draft`),
  published date.
- **Storage**: `job_posts` on the default SQL connection (PostgreSQL `sima`),
  upserted by `(external_id, source)`; rows also carry `content_hash` and the
  normalized `payload`. The bearer token is cached in Redis, not in SQL.
- **Errors**: per-item exceptions are logged and swallowed per page; a missing
  external ID skips the item; HTTP 401/403 evicts the cached token and retries
  once only if a different valid `.env` token exists. `item_count` reports
  items received, not rows written. Earlier page writes are not rolled back on
  a later failure.
- **Privacy**: request authorization headers are never logged; only sanitized
  collection status and errors reach the application log. No candidate contact
  details are stored in job-post rows.

## LinkedIn (operator-provided profile JSON)

- **Authentication**: none. The adapter makes no HTTP requests and consumes no
  session credentials or cookies. `LINKEDIN_LI_AT` is not read by this adapter.
- **Input**: an operator-provided profile object, or one nested under
  `profile`. Accepted aliases are limited to the documented generic fields
  (`full_name`, `headline`, `location`, `profile_url`, `skills`,
  `experience`, `education`).
- **Output**: a normalized, provenance-bearing **preview** only. Missing fields
  stay empty; nothing is inferred. Email and phone-like values are redacted.
- **Storage**: none. The preview is never persisted; persistence, approval,
  deletion, and retention are separate, unimplemented work.
- **Errors**: malformed or unrelated keys are ignored rather than raising;
  the preview is always marked as requiring human approval.
- **Privacy**: contact fields, raw payloads, cookies, and tokens are excluded
  from the preview. A HAR may be reviewed once as a development aid and must
  never enter Git, fixtures, logs, or storage.

## ProcessMaker (planned HR workflow engine)

- **Authentication**: `PROCESSMAKER_TOKEN` (client-provided). Integration is
  gated by `PROCESSMAKER_ENABLED`, which defaults to `false` until credentials
  and process IDs are supplied.
- **Input**: process-start API calls keyed by `PROCESSMAKER_REQ1_PROCESS_ID`
  and `PROCESSMAKER_REQ2_PROCESS_ID`, with
  `PROCESSMAKER_BASE_URL` (default `http://processmaker-app:80`) and
  `PROCESSMAKER_USER_MAP` for identity mapping; retries via
  `PROCESSMAKER_RETRY_TIMES` (default 3).
- **Output**: normalized process-instance status and task references consumed
  by the HR file-completion flow (REQ1/REQ2). BPMN models live under
  `processmaker/models/`.
- **Storage**: process state remains the ProcessMaker system of record; SIMA
  stores only the instance/task references it needs.
- **Errors**: bounded retries with safe defaults; when disabled, calls are
  skipped and the feature is inert rather than failing.
- **Privacy**: only the minimum candidate/employee identifiers required to
  route a task are sent; no contact details or credentials are logged.

## LLM (mimo-adapter transport)

- **Authentication**: `LLM_API_KEY` presented to the adapter service at
  `LLM_BASE_URL` (default `http://mimo-adapter:8000`).
- **Input**: chat-completion requests with `LLM_DEFAULT_MODEL` (default
  `youse`), `LLM_TEMPERATURE`, `LLM_MAX_TOKENS`, `LLM_TIMEOUT`, and
  `LLM_STREAM`.
- **Output**: model completion text (streamed or buffered) consumed by the
  chat service and the final-answer tool.
- **Storage**: no model data is persisted by the adapter; conversation
  persistence is governed by the chat storage layer, not this contract.
- **Errors**: `LLM_MAX_RETRIES` (default 3) with `LLM_KEY_COOLDOWN` (default
  3600s) and `LLM_DAILY_LIMIT` (default 50) guarding the key.
- **Privacy**: prompts and completions are not logged with credentials; keep
  provider keys out of logs and traces.

## Elasticsearch (dashboard search/read-model)

- **Authentication**: `ELASTICSEARCH_USERNAME` / `ELASTICSEARCH_PASSWORD`
  against `ELASTICSEARCH_HOSTS` (default `http://localhost:9200`).
- **Input**: index writes and search queries over the dashboard read model,
  namespaced by `ELASTICSEARCH_INDEX_PREFIX` (default `sima_`).
- **Output**: search hits and aggregations for dashboard filters; the UI
  filter contract stays separate from the Elasticsearch DSL.
- **Storage**: Elasticsearch is the required execution target for dashboard
  search; it is a read model, not the transactional source of truth.
- **Errors**: index/search failures surface as dashboard errors; the
  relational schema is not changed to compensate.
- **Privacy**: index only fields required for search; do not duplicate
  credentials or direct identifiers into the read model.

## Analytics ETL (separate `sima-analytics` boundary)

- **Authentication**: a dedicated read-only SQL account for extraction;
  MongoDB credentials stay local and are never committed.
- **Input**: one analytics record per conversation message, keyed by source
  conversation/message identifiers and source update time for idempotent
  backfills and retries.
- **Output**: sanitized message records — role, sanitized content,
  timestamps, ordering, model/provider, intent, prompt-template
  version/hash, retrieval collection/counts, and tool call summaries.
- **Storage**: a separate MongoDB deployment with its own Compose project,
  volume, credentials, and private network; the operational SQL database is
  never migrated or written by this pipeline.
- **Errors**: a failed extraction/transformation/load is reported as a failed
  run and is retryable; a partial run never returns a success-shaped result.
  The checkpoint advances only after destination writes succeed.
- **Privacy**: no direct identifiers (phones, emails, tokens, source account
  IDs) are copied; a keyed pseudonymous actor key is used only when needed and
  its secret stays outside the repo and dumps. Content that cannot be safely
  sanitized is omitted with a non-sensitive reason.