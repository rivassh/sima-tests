# JobVision-to-chat job-post data flow

This guide describes how JobVision job posts reach a SIMA chat answer, which
stores are involved, and how to investigate a job-count mismatch. It documents
the code path, not a guarantee that a scheduled sync has run successfully or
that the currently configured JobVision account contains a particular number
of posts.

## At a glance

```text
JobVision employer API
  POST GetListOfJobPosts (paged; bearer token from cache or config)
        |
        v
JobVisionClient -> JobVisionResponseNormalizer
        |
        v
JobVisionCollectionService
  normalize, hash, and upsert each post
        |
        v
SIMA PostgreSQL: job_posts
        |
        +--> Chat intent selects jobvision-chat
               |
               v
             DatabaseRetrieval reads matching rows from job_posts
               |
               v
             PromptBuilder adds up to CHAT_TOP_K context rows
               |
               v
             SIMA -> mimo-adapter -> configured LLM provider
               |
               v
             answer returned to user
               |
               +--> PostgreSQL: chat_conversations, chat_messages
```

Redis is used by the JobVision token repository when the configured cache
driver is Redis. It is not the job-post corpus. The chat job-post retrieval
binding is PostgreSQL-backed; it does not query a separate Elasticsearch,
MongoDB, or JobVision database.

## Sequence diagram

The diagram shows the intended code path and its storage boundaries. The
collector schedule is declared in code but was not registered in the checked
Laravel runtime; the external JobVision request also returned HTTP 401 during
the documented read-only check.

```mermaid
sequenceDiagram
    autonumber
    actor User
    actor Operator
    participant Scheduler as Laravel scheduler
    participant Command as JobVisionCollectCommand
    participant Collector as JobVisionCollectionService
    participant Client as JobVisionClient
    participant Cache as Laravel cache (Redis)
    participant API as JobVision employer API
    participant Normalizer as JobVisionResponseNormalizer
    participant SQL as SIMA PostgreSQL
    participant Chat as ChatController / ChatQueryService
    participant Intent as IntentParser
    participant Retrieval as DatabaseRetrieval
    participant Prompt as PromptBuilder
    participant Adapter as mimo-adapter
    participant LLM as configured LLM provider

    Note over Scheduler,Command: A schedule is declared in the legacy Kernel, but schedule:list was empty in the checked runtime. This scheduled trigger is not currently verified as active.
    opt Schedule registered and active
        Scheduler->>Command: jobvision:collect
    end
    opt Manual collection run
        Operator->>Command: php artisan jobvision:collect
    end
    Command->>Collector: collect()
    loop Each API page
        Collector->>Client: fetch page
        Client->>Cache: read cached bearer token
        Cache-->>Client: token, or cache miss
        Note over Client: On cache miss, use JOBVISION_AUTH_TOKEN configuration.
        Client->>API: POST GetListOfJobPosts(page, pageSize)
        alt Authorized
            API-->>Client: Job-post page
            Client-->>Collector: decoded page
            Collector->>Normalizer: normalize each post
            Normalizer-->>Collector: normalized fields and status
            Collector->>SQL: upsert job_posts by external_id + source
            SQL-->>Collector: stored row
        else Unauthorized or request failure
            API-->>Client: HTTP 401 or other request failure
            Client-->>Collector: collection failure
        end
    end
    Note over SQL: Job posts live in PostgreSQL. Redis holds token/cache data, not the job corpus.

    User->>Chat: POST /api/v1/chat/completions
    Chat->>Intent: classify question
    Intent-->>Chat: route to jobvision-chat
    Chat->>Retrieval: retrieve(question, top_k=5)
    Retrieval->>SQL: search title, description, skills
    Note over Retrieval,SQL: This path has no status filter and is a limited text search, not a count or full listing.
    SQL-->>Retrieval: matching job_posts, newest first
    Retrieval-->>Chat: up to five rows
    Chat->>Prompt: build grounded context
    Prompt-->>Chat: messages plus retrieved rows
    Chat->>Adapter: chat request with context
    Adapter->>LLM: OpenAI-compatible request
    LLM-->>Adapter: generated answer
    Adapter-->>Chat: answer
    Chat->>SQL: persist chat_conversations and chat_messages
    Chat-->>User: response

    Note over API,SQL: The configured JobVision request returned 401, so the upstream total and parity with local rows remain unverified.
```

## 1. Ingestion from JobVision

The scheduled collector is registered in `app/Console/Kernel.php`:

- `jobvision:collect` is scheduled every five minutes.
- `jobvision:collect --applications` is scheduled every ten minutes. The
  command always collects job posts first, then optionally crawls applications.
  Consequently, job-post collection is also attempted by the ten-minute
  invocation.
- However, the current Laravel 13 `bootstrap/app.php` loads
  `routes/console.php` and does not register the legacy `App\Console\Kernel`.
  In the running app container, `php artisan schedule:list` returned
  `No scheduled tasks have been defined.` Therefore these two declarations are
  not active in the runtime as currently configured; a scheduler process alone
  cannot run them until they are registered through the active Laravel
  bootstrap.

`JobVisionCollectCommand` calls `JobVisionCollectionService::collect()`.
`JobVisionClient` calls the configured employer API endpoint (default:
`https://employerapi.jobvision.ir/api/v1.0/JobPost/GetListOfJobPosts`) with a
bearer token and a paged request. The default page size is 20. The token is read
from the Laravel cache first, falling back to `JOBVISION_AUTH_TOKEN`; token
updates are stored through the configured cache driver.

### Safely rotating an expired token

The collector does not have a verified JobVision refresh-token endpoint or
refresh credential, so it cannot obtain a new token automatically. When the
provider issues a new employer bearer token, store it in the ignored local
`.env` file or an approved secret manager; never put it in a command argument,
ticket, or log. Restrict a local `.env` file to its owner (`chmod 600 .env`).

When `.env` has been updated, reload Laravel configuration and copy the new
value into the cache (which otherwise takes precedence over `.env`):

```bash
sudo docker compose --profile dev exec -T sima-app php artisan config:clear
sudo docker compose --profile dev exec -T sima-app php artisan jobvision:set-token --from-env
```

Alternatively, run `php artisan jobvision:set-token` without options and enter
the token at its hidden prompt. Do not pass a token as a positional argument.
The crawler checks a JWT `exp` claim before use, clears expired cached values,
and on HTTP 401/403 evicts the rejected cached token and retries once only if
a different valid `.env` token is available. If the retry is also rejected,
or the `.env` token is rejected, collection fails with a generic refresh
instruction; obtain a fresh employer token through JobVision's authorized
operator flow and repeat the steps above. Non-JWT tokens have no locally
verifiable expiry and rely on the provider's 401/403 response.

After confirming collection is authorized, run it explicitly:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan jobvision:collect
```

This last command writes or updates `job_posts`; it is not a read-only
connectivity check.

`JobVisionResponseNormalizer` maps known JobVision field aliases into SIMA
fields, including the external post ID, title, company, city, description,
skills, experience, employment type, status, and publication date.
`JobVisionCollectionService` then writes to the configured default SQL
connection, whose development Compose configuration is PostgreSQL database
`sima`:

An authenticated operator can also trigger a one-time collection from the chat
using the persistent **دریافت داده و رزومه‌های جدید از JobVision** action or by
typing `get data` / `دریافت دیتا`. This is a dedicated authenticated API route,
not an LLM tool: it collects job posts first, then crawls application/resume
profiles, and reports stored/failed counts in the chat. Concurrent manual
collection requests are rejected while a crawl is in progress. This manual
action does not depend on Laravel Scheduler being active.

| Destination | Data written | Purpose |
|---|---|---|
| `job_posts` | `external_id`, `source`, title, company, location, description, skills, experience, employment type, mapped status, published date, `content_hash`, and normalized `payload` | Current job-post records queried by chat |
| Laravel cache (Redis in the Compose configuration) | JobVision bearer token and token-expiry cache key | API authentication, not job data |
| Laravel application log | Collection status and sanitized errors | Operational diagnostics; request authorization headers are not logged |

The collector looks up an existing row by `(external_id, source)` and updates
it, otherwise it inserts a row. The schema also defines `external_id` as a
unique nullable column. Repeated successful collection therefore updates
matching rows rather than intentionally creating another row for each poll.
The `content_hash` is stored, but the collector does not use a saved sync
watermark or a dedicated sync-run ledger.

### What the current collector does not guarantee

- It does not delete a local row merely because that ID is absent from a later
  API response. It also does not mark unobserved rows stale.
- The API request uses `statusId: -1`; post status is mapped to `active`,
  `closed`, or `draft` during normalization/upsert. Missing status defaults to
  `active`.
- A missing external ID causes that item to be skipped. Per-item exceptions
  are logged and swallowed by `processPage()`, so the overall collection can
  still report success even if some fetched records were not written.
- `item_count` is the number of items received from JobVision, not the number
  of rows successfully inserted or updated.
- If fetching fails after earlier pages were processed, those earlier page
  writes are not rolled back as one all-or-nothing transaction.
- `--max-pages` is declared by the command but is not passed into the
  collection service in the inspected implementation.

`JobPostsSeeder` contains six sample job records and returns without adding
them if `job_posts` already contains any row. This is development seed data,
not evidence of the current JobVision API total.

## 2. Chat retrieval and answer

For the observed `/api/v1/chat/completions` request, the relevant path is
`ChatController` -> `ChatQueryService`. Chat history is resolved and merged
with the current client messages before intent classification. The intent
parser routes job-list questions to the `jobvision-chat` collection unless the
caller explicitly supplies another collection.

`config/collections.php` defines `jobvision-chat` as a table-backed collection
whose source is `job_posts`. `ChatServiceProvider` binds
`RagRetrieverInterface` to `DatabaseRetrieval`. Thus the normal chat read path
queries the SQL table directly. The separate `CollectionIndexer` and
`document_chunks`/pgvector code exist, but they are not the retriever bound for
this chat path.

For auto-grounded completions, `ChatQueryService` first checks whether the
source table has any rows. It then asks `DatabaseRetrieval` to search up to
`CHAT_TOP_K` rows (default 5). Retrieval tokenizes the question and uses
case-insensitive substring matching across `title`, `description`, and
`skills`; matching terms are combined with OR conditions. Results are ordered
by `created_at` descending, not by a relevance score. This query does not
filter by `source` or `status`.

The matching rows are formatted as context and sent with the messages to the
configured LLM through `MimoAdapterChatProvider` and the `mimo-adapter`
service. When tools are enabled, the server may also send tool definitions and
execute model-requested tools. The answer is returned to the caller and the
user/assistant messages are persisted in the same SQL database in
`chat_conversations` and `chat_messages`. Redis may also hold cache/session or
rate-limit state according to the active application configuration.

## 3. What the reported “15 jobs” means (and does not mean)

The Telescope request captured for the question “عناوین شغلی موجود رو لیست کن”
shows a query equivalent to `select count(*) ... from job_posts limit 1`. In
the current code this is the `hasKnowledgeBaseRows()` existence check:
Laravel evaluates the aggregate and the caller uses it only as a boolean
(`> 0`). That count is not included in the retrieved context or passed to the
LLM as the total number of jobs.

The next retrieval is a text search limited by `CHAT_TOP_K` (default 5), not an
enumeration or count of every row. It can return fewer than five matches, and
the search includes closed/draft rows because it has no status predicate. The
LLM may therefore list only titles present in the retrieved subset. A response
listing four titles neither proves that only four rows exist nor proves that
the sync is missing eleven rows.

### Read-only database snapshot (2026-11-02)

The running SIMA PostgreSQL database was queried read-only through the app
container. It contained 137 `job_posts` rows, all with `source = jobvision`:

| Stored status | Rows |
|---|---:|
| `active` | 15 |
| `closed` | 105 |
| `draft` | 17 |
| **Total** | **137** |

The 15 rows currently marked active had these titles:

- Data Analyst
- DevOps Engineer
- Front-End Engineer (Vue.js)
- HR Recruitment Specialist
- Python Django Developer
- Senior Backend Developer (Laravel)
- بازرس ساخت یا پوشش لوله
- تکنسین آزمایشگاه
- سرپرست بازرگانی
- سرپرست پشتیبانی
- کارشناس آزمایشگاه
- کارشناس تضمین کیفیت
- کارشناس هماهنگ‌کننده بازرسی فنی
- مدیر فنی بازرسی
- مهندس نفت - بهره‌برداری

The exact question text was also passed to the configured retriever with the
default `top_k = 5`. It returned five rows and four distinct titles, matching
the four titles in the chat answer. **All five retrieved database rows were
marked `closed`.** One title occurred twice because two separate rows had that
title. This confirms that the answer was drawn from a small, status-unfiltered
retrieval subset, not from an enumeration of the 15 active rows.

This is direct evidence of a chat retrieval/filtering problem for the observed
answer. Separately, a single-page, read-only request to the configured JobVision
list endpoint returned HTTP 401; it returned no `totalCount` or `tabsCount`.
The token repository had no cached token and fell back to the configured
credential. The collector maps a 401/403 response to a token-expired failure.
The latest `job_posts.updated_at` value at this check was
`2026-11-02 07:01:25` (database timestamp, timezone not attached).

The local database currently has 15 rows marked active, but parity with the
current JobVision account remains unverified because its endpoint did not
authorize the read-only request. Taken together, the runtime also has no
registered Laravel schedule tasks, and the configured API credential is
currently rejected; either issue prevents relying on automatic sync. These
observations do not establish which condition caused the current table
contents. The local snapshot describes the database at the time of this check,
not a durable count.

For an explicit request to list currently open jobs, retrieval should filter
`source = jobvision` and `status = active` before applying any result limit.
If the intent is to return every active title, use a deterministic listing
path sized/paginated for the full result set rather than relying on the
default five-row RAG context. No application behavior was changed as part of
this documentation task.

## 4. Read-only checks for developers

Run these from the SIMA project root in an environment where its app container
and database are already running. They issue SELECT-only queries; do not run
`jobvision:collect` merely to count records because that command writes to
`job_posts`. Use `sudo docker compose` on hosts where the Docker daemon requires
elevated access; omit `sudo` where the account already has access.

Count local posts by source and mapped status:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan tinker --execute='$rows = DB::table("job_posts")->select("source", "status")->selectRaw("COUNT(*) AS records")->groupBy("source", "status")->orderBy("source")->orderBy("status")->get(); echo $rows->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

Review the local post IDs, titles, and timestamps:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan tinker --execute='$rows = DB::table("job_posts")->select("id", "external_id", "source", "title", "status", "published_at", "created_at", "updated_at")->orderBy("source")->orderBy("title")->get(); echo $rows->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

Check for missing external IDs and duplicate IDs:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan tinker --execute='$missing = DB::table("job_posts")->whereNull("external_id")->count(); $duplicates = DB::table("job_posts")->select("external_id")->whereNotNull("external_id")->groupBy("external_id")->havingRaw("COUNT(*) > 1")->get(); echo json_encode(["missing_external_id" => $missing, "duplicate_external_ids" => $duplicates], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

Reproduce the exact chat retrieval and inspect the returned rows' status:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan tinker --execute='$hits = app(\App\Modules\Chat\Contracts\RagRetrieverInterface::class)->retrieve("jobvision-chat", "عناوین شغلی موجود رو لیست کن", 5); $ids = array_map(fn ($row) => $row->metadata->doc_id, $hits); $rows = DB::table("job_posts")->whereIn("id", $ids)->select("id", "source", "title", "status")->orderBy("id")->get(); echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

To establish a true sync discrepancy, compare these local results with a
read-only count from the same authorized JobVision account and the API's
pagination totals (`totalCount`/`tabsCount`). Record the observation time and
account/tenant context, and compare external IDs—not just title counts.
`jobvision:collect` reports fetched item counts, not successful upsert counts,
so its success message alone is insufficient to validate parity. Do not copy
bearer tokens into commands, tickets, or logs.

Useful operational commands:

```bash
sudo docker compose --profile dev exec -T sima-app php artisan schedule:list
sudo docker compose --profile dev exec -T sima-app php artisan telescope:list request --limit=50
```

`schedule:list` showed no tasks in the checked runtime, even though
`app/Console/Kernel.php` contains the legacy declarations. In Telescope, inspect
the request batch and relevant queries; do not interpret the
`hasKnowledgeBaseRows()` aggregate as a total supplied to the model. To restore
JobVision collection, register the schedules through the active Laravel 13
bootstrap and provide a valid JobVision credential through the approved secret
management process; do not paste a token into source control or chat.

## 5. Code entry points

- `app/Console/Kernel.php` — scheduled collector declarations.
- `app/Console/Commands/JobVisionCollectCommand.php` — `jobvision:collect`
  command and optional application crawl.
- `app/Services/Talent/Crawlers/JobVisionClient.php` — paginated JobVision API
  requests and token use.
- `app/Services/Talent/Crawlers/JobVisionCollectionService.php` — page loop,
  normalization, and `job_posts` upserts.
- `app/Services/Chat/Parsers/JobVisionResponseNormalizer.php` — API field
  aliases and status normalization.
- `app/Models/JobPost.php` and `database/migrations/*job_posts*` — model and
  SQL schema.
- `config/services.php` — JobVision endpoint, page size, source key, and token
  environment-variable names.
- `config/collections.php` — `jobvision-chat` source table and searchable
  columns.
- `app/Providers/ChatServiceProvider.php` — chat retriever binding.
- `app/Modules/Chat/Services/IntentParser.php` — job intent/collection routing.
- `app/Modules/Chat/Rag/DatabaseRetrieval.php` — SQL text search and result
  limit.
- `app/Modules/Chat/Services/ChatQueryService.php` — auto-grounding, LLM
  orchestration, and history persistence.
- `app/Modules/Chat/Repositories/DatabaseConversationRepository.php` —
  `chat_conversations` / `chat_messages` persistence.

## 6. Logging and source-tree note

The job-post `JobVisionClient` logs request status and sanitized errors; it
must not log authorization headers or bearer-token values. Other application
logging may still contain JobVision payload or candidate data, so do not paste
raw logs into tickets or public channels. Keep the token in the configured
secret/cache mechanism.

This guide was written against the local SIMA worktree on 2026-11-02. That
worktree already had many uncommitted changes, including in chat orchestration
files. The documented job-post path was checked against the current files and
the captured Telescope request; re-check the entry points after those local
changes are reconciled before using this as a release-specific runbook.
