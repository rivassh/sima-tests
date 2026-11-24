# SIMA — Performance Report & Roadmap

**Project:** ســـیــمـا (Integrated Talent Acquisition, ATS, and Performance Management SaaS)  
**Generated:** 2026-11-23  
**Laravel Version:** 13 / PHP 8.3 / PostgreSQL 16  
**Source:** git history (52 recent commits), `CHANGELOG.md`, `TODO.md`, `docs/`

---

## 1. Executive Summary

SIMA is a modular Laravel monolith with clean architecture and domain-driven design.

| Dimension | Completion |
|---|---|
| Core modules (HR, RBAC, Talent AI, Search, Generative UI, Infra) | 100% |
| Monitoring (Pulse, Telescope, Horizon) | 90% installed / 70% tuned |
| Performance layer (caching, indexes, eager loading) | 45% |
| Roadmap Priority 1 (Critical fixes) | 95% |
| Roadmap Priority 2 (Security & Stability) | 75% |
| Roadmap Priority 3 (Medium features) | 40% |
| Roadmap Priority 4 (Performance & Polish) | 15% |
| **Overall platform completion** | **85%** |

---

## 2. Performance — What Is Done

### 2.1 Monitoring & Observability — 90%

| Tool | Location | Status |
|---|---|---|
| Laravel Pulse | `config/pulse.php`, `AppServiceProvider.php:56` | Installed, admin-only `/pulse` |
| Laravel Telescope | `config/telescope.php` | Installed |
| Laravel Horizon | `config/horizon.php` | Installed |

### 2.2 Caching — 60%

| Cache | Location | Status |
|---|---|---|
| JobVision token cache (Redis, survives restart) | `app/Repositories/CacheJobVisionTokenRepository.php` | Done |
| UiRenderer FIFO cache | `app/Services/UI/Rendering/UiRenderer.php:58` | Done |
| CollectionIndexer TTL cache | `app/Providers/ChatServiceProvider.php:100` | Done |
| DeduplicationService local hash cache | `app/Services/Security/DeduplicationService.php:38` | Done |
| Redis layer for frequent data / search results (TTL 5–15 min) | `TODO.md:97` | Not done |
| RBAC permissions cache (TTL 1h) | `TODO.md:100` | Not done |
| HR org structure cache | `TODO.md:101` | Not done |

### 2.3 Rate Limiting — 70%

| Limit | Location | Status |
|---|---|---|
| Chat: 10 req/min per user/IP | `AppServiceProvider.php:69` | Done |
| Screen: 10 req/min | `AppServiceProvider.php:69` | Done |
| Custom `RateLimitMiddleware` on HR/RBAC/Search groups | `app/Http/Middleware/RateLimitMiddleware.php` | Done |
| Per-endpoint LLM token budget / cost guard | `TODO.md:64` | Not done |

### 2.4 Database / Query Optimization — 40%

| Optimization | Location | Status |
|---|---|---|
| Fixed `distinct()->pluck()` 500 on soft-deleted tables | `MEMORY-historical-discovered.md:24` | Done |
| Elasticsearch hybrid search (BM25 Persian Hazm + vector) | `app/Services/Search/` | Done |
| `top_k` clamping + distance threshold | `app/Services/Search/` | Done |
| Eager loading (`with('notes')`) | `TODO.md:104` | Not done |
| Query-level pagination | `TODO.md:105` | Not done |
| DB indexes on frequent filters | `TODO.md:106` | Not done |

### 2.5 Chat Stability — 85%

| Fix | Location | Status |
|---|---|---|
| Forced synthesis + sanitization on tool-loop exhaustion | `app/Modules/Chat/Services/ChatQueryService.php` | Done |
| Reasoning fields stripped at provider boundary | `app/Modules/Chat/Adapters/MimoAdapterChatProvider.php` | Done |
| Duplicate `tool_execution_start` removed | `app/Modules/Chat/Services/ChatQueryService.php:1678` | Done |
| Streaming args/results sanitized | `app/Modules/Chat/Services/ToolSanitizer.php:18` | Done |

---

## 3. Known Issues & Risks

| Issue | Impact | Status |
|---|---|---|
| Full test suite OOM-killed (SIGKILL) with parallel workers | High | Run single files; disable `--parallel` or add host memory |
| Docker `memory_limit=1G` via `-d` ignored at bootstrap | Medium | Use `/usr/local/etc/php/conf.d/99-*.ini` |
| Dashboard 500 if `public/build/manifest.json` missing | Medium | Vite build required or guard `@vite` |
| HR stats endpoint mismatch (`/api/v1/hr/stats` vs `/overview`) | Low | Fixed in CHANGELOG; verify routing |

---

## 4. Roadmap — Remaining Work with Percentages

### Priority 1 — Critical (Fix Immediately): 95%
- Route files, duplicate `User.php` methods, artisan entry point, SSE handler — Done.

### Priority 2 — High (Security & Stability): 75%

Done:
- Rate limiting, Form Request validation, SearchServiceProvider registration, RBAC Seeder.
- SSE Guard Rails (all 8 layers): Circuit Breaker (L4), language detection (L5), security categorization (L6), human/static fallback (L7), queue/async layer (L8).

Pending:
- **Cost/budget guard layer** — per-user per-day token tracking, hard daily limit, reject stream if budget exceeded — **0%** (`TODO.md:64`).
- **Structured output validation layer** — validate LLM/tool output against JSON schema, `error` event on mismatch — **0%** (`TODO.md:68`).

### Priority 3 — Medium (Functionality): 40%

| Item | Location | Completion |
|---|---|---|
| Crawler controllers (JobVision, Jobinja, LinkedIn) + real API, retry logic | `TODO.md:76` | 20% |
| API Response standardization (`ApiResponse` class) | `TODO.md:81` | 10% |
| API versioning (`/api/v1/` prefix) | `TODO.md:86` | 10% |
| Health check endpoint (DB / Elasticsearch / LLM adapter) | `TODO.md:90` | 20% |
| HPHT candidate seeding (100+ candidates, SolidWorks/CATIA, FEA, metallurgy) | `TODO.md:134` | 0% |
| Chat history persistence per user (`/chat/history`, cross-device sync) | `TODO.md:140` | 30% |
| Mobile-only auth (OTP future) | `TODO.md:151` | 10% |
| Background proactive token refresh loop (5-min ticker) | `TODO.md:168` | 0% |

### Priority 4 — Low (Performance & Polish): 15%

| Item | Location | Completion |
|---|---|---|
| Redis caching layer | `TODO.md:97` | 10% |
| DB query optimization (eager loading, indexes, pagination) | `TODO.md:103` | 20% |
| Laravel events (`CandidateStatusChanged`, `JobCrawled`, etc.) | `TODO.md:108` | 0% |
| Queue integration (Horizon monitoring, queued emails/crawlers/search) | `TODO.md:113` | 20% |
| API documentation (OpenAPI/Swagger) | `TODO.md:118` | 0% |
| Security headers (CSP, X-Frame-Options, etc.) | `TODO.md:123` | 0% |
| **Design-token single source of truth** (brand/theme tokens in `config/theme.php`, `SIMA_THEME_*` overrides, build-time substitution via `scripts/sima-design-tokens.php` into `resources/css/design-tokens.css`) | `config/theme.php:28-61`, `scripts/sima-design-tokens.php:36-118` | **100%** |

---

## 5. Implementation Schedule — Granular (≤2h Tasks)

Baseline: **2026-11-23**. Every task ≤ 2 hours. Each day ends with a committed deliverable. Each week ends with Review/QA/R&D. All percentage updates go to `PERFORMANCE_AND_ROADMAP.md` + `CHANGELOG.md` before commit (per `AGENTS.md`).

### Week 1 — P1 Critical Finish (2026-11-23 → 2026-11-27)

| Day | Task (≤2h) | Deliverable (committed EOD) |
|---|---|---|
| Mon 11-23 | T1.1 Audit remaining P1 items from `TODO.md:19-32` | `P1_audit.md` list |
| Mon 11-23 | T1.2 Fix duplicated `hasRole()`/`hasPermission()` in `User.php` | `app/Models/User.php` cleaned |
| Tue 11-24 | T1.3 Fix artisan entry point — remove non-existent bootstrap includes | `artisan` loads cleanly (`php -l`) |
| Tue 11-24 | T1.4 Fix SSE Handler path in `SseStreamingController.php` | SSE references correct class |
| Wed 11-25 | T1.5 Verify all route files auto-load via `bootstrap/app.php` | `php artisan route:list` no errors |
| Wed 11-25 | T1.6 Run full syntax check on all modified PHP files | `php -l` Exit Code 0 |
| Thu 11-26 | **Review/QA:** Peer review P1 diffs, run lint (`pint`), run available tests | Review notes + green tests |
| Fri 11-27 | **Weekly Summary:** P1 at 100%, update `PERFORMANCE_AND_ROADMAP.md` §4 + `CHANGELOG.md` | Committed docs |

**Week 1 R&D:** None (fix-only week).

---

### Week 2–3 — P2 High: Cost/Budget Guard (2026-11-27 → 2026-12-04)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Fri 11-27 | T2.1 Design `TokenBudget` model + migration (user_id, date, tokens_used, daily_limit) | Migration file |
| Mon 11-30 | T2.2 Create `TokenBudgetService` (track, check, reset daily) | `app/Services/TokenBudgetService.php` |
| Mon 11-30 | T2.3 Wire budget check into `ChatQueryService` before stream | Stream rejects when budget exceeded |
| Tue 12-01 | T2.4 Add `chat.budget.daily_limit` config to `config/chat.php` | Config + `.env` example |
| Tue 12-01 | T2.5 Create `TokenBudgetObserver` or middleware to increment on response | Budget increments per turn |
| Wed 12-02 | T2.6 Add `GET /api/v1/chat/budget` endpoint (user budget status) | Route + controller |
| Wed 12-02 | **Review/QA:** Unit tests for `TokenBudgetService` (boundary: limit reached, not reached) | `tests/Unit/TokenBudgetTest.php` |
| Thu 12-03 | **R&D:** Test budget reset at midnight (timezone handling) | Reset logic verified |
| Fri 12-04 | **Weekly Summary:** P2 Cost/Budget at 100%, update docs | Committed docs |

---

### Week 4–5 — P2 High: Structured Output Validation (2026-12-04 → 2026-12-11)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Fri 12-04 | T2.7 Create `StructuredOutputValidator` (JSON schema validation) | `app/Services/StructuredOutputValidator.php` |
| Mon 12-07 | T2.8 Integrate validator into `ChatQueryService` after LLM response | Validation before client |
| Mon 12-07 | T2.9 Add `chat.tools.schema.*` config section | `config/chat.php` |
| Tue 12-08 | T2.10 Emit `error` event on schema mismatch (streaming + non-streaming) | `error` SSE event |
| Tue 12-08 | **Review/QA:** Unit tests for validator (valid, invalid, missing keys) | `tests/Unit/StructuredOutputValidatorTest.php` |
| Wed 12-09 | **R&D:** Test against opis/json-schema v2.3 performance | Benchmark notes |
| Thu 12-10 | T2.11 End-to-end test: invalid schema → `error` event, valid → pass | Feature test |
| Fri 12-11 | **Weekly Summary:** P2 Structured Output at 100%, M1 reached, update docs | Committed docs |

**M1 (2026-12-11):** P2 complete — security & stability guardrails ready for production.

---

### Week 6 — P3 Medium: Health Check Endpoint (2026-12-11 → 2026-12-18)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 12-14 | T3.1 Create `HealthCheckService` (DB, Elasticsearch, LLM adapter) | `app/Services/HealthCheckService.php` |
| Mon 12-14 | T3.2 Add `GET /api/v1/health` route (public) | Route + controller |
| Tue 12-15 | T3.3 Return 200 when all healthy, 503 when degraded | Controller logic |
| Tue 12-15 | **Review/QA:** Test health endpoint with DB down (simulate) | `tests/Feature/HealthTest.php` |
| Wed 12-16 | **R&D:** Determine which Pulse metrics to expose via health | Notes |
| Thu 12-17 | T3.4 Wire health into Pulse dashboard if applicable | Pulse integration |
| Fri 12-18 | **Weekly Summary:** Health check at 100%, update docs | Committed docs |

---

### Week 7–10 — P3 Medium: Crawler Controllers (2026-12-18 → 2027-01-08)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 12-21 | T3.5 Create `CrawlerController` base + JobVision controller | `app/Http/Controllers/Crawler/` |
| Mon 12-21 | T3.6 JobVision `collect` endpoint + retry logic | Controller |
| Tue 12-22 | T3.7 Jobinja controller + endpoint | Controller |
| Tue 12-22 | **Review/QA:** Test crawler error handling (network failure) | `tests/Feature/CrawlerTest.php` |
| Wed 12-23 | T3.8 LinkedIn controller + endpoint | Controller |
| Wed 12-23 | **R&D:** Compare API rate limits for all 3 crawlers | Rate limit notes |
| Thu 12-24 | T3.9 Add scheduled commands (JobVision 5min, candidates 10min) | `Kernel.php` |
| Fri 12-25 | **Weekly Summary:** Crawlers at 50%, update docs | Committed docs |

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 12-28 | T3.10 Crawler orchestration: error handling + retry + backoff | `CrawlerOrchestrator` |
| Mon 12-28 | **Review/QA:** Test retry logic (3 attempts, exponential backoff) | Test file |
| Tue 12-29 | T3.11 Crawler progress indicator (collection in progress) | Frontend progress |
| Tue 12-29 | T3.12 Crawler timeout handling | Timeout logic |
| Wed 12-30 | **R&D:** Test against real JobVision sandbox (if available) | Sandbox results |
| Thu 12-31 | T3.13 Crawler logging + audit trail | Log entries |
| Fri 01-01 | **Weekly Summary:** Crawlers at 100%, update docs | Committed docs |

---

### Week 11 — P3 Medium: API Response Standardization (2027-01-08 → 2027-01-15)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 01-11 | T3.14 Create `ApiResponse` class (`success()`/`error()`/`paginate()`) | `app/Http/ApiResponse.php` |
| Mon 01-11 | T3.15 Apply `ApiResponse` to `CandidateController` | 1 controller |
| Tue 01-12 | T3.16 Apply `ApiResponse` to `JobPostController` | 1 controller |
| Tue 01-12 | **Review/QA:** Verify response format consistency across 2 controllers | Diff review |
| Wed 01-13 | T3.17 Apply `ApiResponse` to remaining HR controllers | All HR controllers |
| Wed 01-13 | **R&D:** Check if any frontend expects old format | Compatibility notes |
| Thu 01-14 | T3.18 Apply `ApiResponse` to chat/search controllers | All remaining |
| Fri 01-15 | **Weekly Summary:** API standardization at 100%, update docs | Committed docs |

---

### Week 12 — P3 Medium: API Versioning (2027-01-15 → 2027-01-22)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 01-18 | T3.19 Audit existing routes for `/api/v1/` prefix | Route audit doc |
| Mon 01-18 | T3.20 Create versioned route group wrapper | Route helper |
| Tue 01-19 | T3.21 Migrate HR routes to `/api/v1/hr/*` | HR routes |
| Tue 01-19 | **Review/QA:** Verify no 404s on migrated routes | `route:list` check |
| Wed 01-20 | T3.22 Migrate chat/search routes | Chat/search routes |
| Wed 01-20 | **R&D:** Plan backward-compatible redirect for old prefixes | Redirect notes |
| Thu 01-21 | T3.23 Add version header / documentation note | Headers |
| Fri 01-22 | **Weekly Summary:** API versioning at 100%, update docs | Committed docs |

---

### Week 13–14 — P3 Medium: Chat History Persistence (2027-01-22 → 2027-02-05)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 01-25 | T3.24 User-keyed `chat_conversations` migration (user_id column) | Migration |
| Mon 01-25 | T3.25 Save conversation to DB keyed by user_id | Model update |
| Tue 01-26 | T3.26 `GET /api/v1/chat/history` endpoint (list per user) | Route + controller |
| Tue 01-26 | **Review/QA:** Test history list pagination | Test file |
| Wed 01-27 | T3.27 Frontend `/chat/history` list UI | Blade/Vue view |
| Wed 01-27 | **R&D:** Cross-device sync strategy (server vs localStorage) | Strategy doc |
| Thu 01-28 | T3.28 Restore conversation from history on load | Frontend restore |
| Fri 01-29 | **Weekly Summary:** Chat history at 50%, update docs | Committed docs |

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 02-01 | T3.29 Delete conversation endpoint | Route + controller |
| Mon 02-01 | **Review/QA:** Test history CRUD (list/show/delete) | Test file |
| Tue 02-02 | T3.30 Cross-device sync via server (save on turn end) | Sync logic |
| Tue 02-02 | **R&D:** Test sync across two simulated devices | Sync test |
| Wed 02-03 | T3.31 LocalStorage fallback when offline | Fallback logic |
| Wed 02-03 | T3.32 Merge local + server history on reconnect | Merge logic |
| Fri 02-05 | **Weekly Summary:** Chat history at 100%, update docs | Committed docs |

---

### Week 15 — P3 Medium: Mobile-only Auth (OTP) (2027-02-05 → 2027-02-12)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 02-08 | T3.33 Phone login route + controller (no OTP initially) | `/auth/phone` |
| Mon 02-08 | T3.4 OTP verification controller + route | `/auth/verify-otp` |
| Tue 02-09 | T3.35 Associate chat history with user identity | Chat ↔ user link |
| Tue 02-09 | **Review/QA:** Test OTP flow (valid/invalid code) | `tests/Feature/OtpTest.php` |
| Wed 02-10 | **R&D:** OTP provider options (Twilio, local, dev code 123456) | Provider notes |
| Thu 02-11 | T3.36 Dev-mode OTP (accept 123456 in local/dev) | `OtpService` dev check |
| Fri 02-12 | **Weekly Summary:** Mobile auth at 100%, update docs | Committed docs |

---

### Week 16 — P3 Medium: HPHT Candidate Seeding (2027-02-12 → 2027-02-19)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 02-15 | T3.37 Seed file: 100+ HPHT candidates (mechanical eng) | `database/seeders/` |
| Mon 02-15 | T3.38 Skills: SolidWorks, CATIA, FEA, metallurgy, CNC | Seed data |
| Tue 02-16 | T3.39 Run `php seed_candidates3.php` to populate | Seeded DB |
| Tue 02-16 | **Review/QA:** Verify 100+ records in `candidates` table | DB count check |
| Wed 02-17 | T3.40 Verify search works on seeded data | Search test |
| Wed 02-17 | **R&D:** HPHT skill keyword extraction for search | Keyword list |
| Thu 02-18 | T3.41 Add HPHT filter to search endpoint | Search filter |
| Fri 02-19 | **Weekly Summary:** HPHT seeding at 100%, update docs | Committed docs |

---

### Week 17 — P3 Medium: Background Token Refresh Loop (2027-02-19 → 2027-02-26)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 02-22 | T3.42 Scheduled command: `jobvision:refresh-token` (5-min ticker) | Command |
| Mon 02-22 | T3.43 Threshold check: renew only when remaining < 5 min | Logic |
| Tue 02-23 | T3.44 No live JobVision call during silent tick (local math only) | Verified |
| Tue 02-23 | **Review/QA:** Unit test threshold boundary (fire exactly at threshold) | `tests/Unit/TokenRefreshTest.php` |
| Wed 02-24 | T3.45 Config source fallback (`getCurrentToken` → `setToken`) | Fallback |
| Wed 02-24 | **R&D:** Test recovery when `JOBVISION_AUTH_TOKEN` deleted | Recovery test |
| Thu 02-25 | T3.46 Log warning if 401/403 follows stored-value refresh | Logging |
| Fri 02-26 | **Weekly Summary:** Token refresh at 100%, M2 reached, update docs | Committed docs |

**M2 (2027-02-26):** P3 complete — all medium functionality delivered.

---

### Week 18–19 — P4 Low: Redis Caching Layer (2027-02-26 → 2027-03-05)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 03-01 | T4.1 Redis cache for frequent data (config) | `config/cache.php` |
| Mon 03-01 | T4.2 Cache search results TTL 5–15 min | Search cache |
| Tue 03-02 | T4.3 Cache RBAC permissions TTL 1h | Permission cache |
| Tue 03-02 | **Review/QA:** Test cache hit/miss behavior | `tests/Unit/CacheTest.php` |
| Wed 03-03 | T4.4 Cache HR organizational structure | Org cache |
| Wed 03-03 | **R&D:** Redis eviction policy (LRU) sizing | Sizing notes |
| Thu 03-04 | T4.5 Cache invalidation on data change | Invalidation logic |
| Fri 03-05 | **Weekly Summary:** Redis caching at 100%, update docs | Committed docs |

---

### Week 20 — P4 Low: DB Query Optimization (2027-03-05 → 2027-03-12)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 03-08 | T4.6 Eager loading `with('notes')` in repositories | Repository updates |
| Mon 03-08 | T4.7 Query-level pagination for candidates | Pagination |
| Tue 03-09 | T4.8 DB indexes on frequent filters (status, job_post_id) | Migrations |
| Tue 03-09 | **Review/QA:** EXPLAIN ANALYZE on key queries | Query plan notes |
| Wed 03-10 | T4.9 Index on `candidates.board_status` | Migration |
| Wed 03-10 | **R&D:** Slow query log setup | Log config |
| Thu 03-11 | T4.10 Optimize kanban board query | Kanban query |
| Fri 03-12 | **Weekly Summary:** DB optimization at 100%, update docs | Committed docs |

---

### Week 21 — P4 Low: Laravel Events (2027-03-12 → 2027-03-19)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 03-15 | T4.11 Create `CandidateStatusChanged` event | Event class |
| Mon 03-15 | T4.12 Create `JobCrawled` event | Event class |
| Tue 03-16 | T4.13 Create `PermissionUpdated` event | Event class |
| Tue 03-16 | **Review/QA:** Test events fire on state change | Event test |
| Wed 03-17 | T4.14 Create `DepartmentReorganized` event | Event class |
| Wed 03-17 | **R&D:** Event subscribers vs listeners decision | Decision doc |
| Thu 03-18 | T4.15 Register events in `EventServiceProvider` | Registration |
| Fri 03-19 | **Weekly Summary:** Events at 100%, update docs | Committed docs |

---

### Week 22 — P4 Low: Queue Integration (2027-03-19 → 2027-03-26)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 03-22 | T4.16 Horizon monitoring config for queues | `config/horizon.php` |
| Mon 03-22 | T4.17 Queued email notifications | Queued mail |
| Tue 03-23 | T4.18 Queued crawler tasks | Queued jobs |
| Tue 03-23 | **Review/QA:** Test Horizon dashboard loads | Dashboard check |
| Wed 03-24 | T4.19 Queued search index updates | Search indexer job |
| Wed 03-24 | **R&D:** Queue failure handling + retries | Failure strategy |
| Thu 03-25 | T4.20 Failed job table + retry logic | Failed jobs |
| Fri 03-26 | **Weekly Summary:** Queue integration at 100%, update docs | Committed docs |

---

### Week 23–24 — P4 Low: API Documentation (OpenAPI/Swagger) (2027-03-26 → 2027-04-02)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 03-29 | T4.21 Install OpenAPI/Swagger package | Package install |
| Mon 03-29 | T4.22 Document HR endpoints (20 endpoints) | HR docs |
| Tue 03-30 | T4.23 Document chat endpoints (15 endpoints) | Chat docs |
| Tue 03-30 | **Review/QA:** Verify Swagger UI loads | UI check |
| Wed 03-31 | T4.24 Document search/auth endpoints (10 endpoints) | Search/auth docs |
| Wed 03-31 | **R&D:** OpenAPI 3.0 vs 3.1 compatibility | Version notes |
| Thu 04-01 | T4.25 Add examples to all documented endpoints | Examples |
| Fri 04-02 | **Weekly Summary:** API docs at 100%, update docs | Committed docs |

---

### Week 25 — P4 Low: Security Headers (2027-04-02 → 2027-04-09)

| Day | Task (≤2h) | Deliverable |
|---|---|---|
| Mon 04-05 | T4.26 Create security headers middleware | Middleware class |
| Mon 04-05 | T4.27 CSP header configuration | CSP config |
| Tue 04-06 | T4.28 X-Frame-Options: DENY | Header |
| Tue 04-06 | **Review/QA:** Test headers present on all responses | Header test |
| Wed 04-07 | T4.29 X-Content-Type-Options: nosniff | Header |
| Wed 04-07 | **R&D:** Header impact on legacy clients | Compatibility notes |
| Thu 04-08 | T4.30 Register middleware globally | Kernel registration |
| Fri 04-09 | **Weekly Summary:** Security headers at 100%, M3 reached, update docs | Committed docs |

**M3 (2027-04-09):** P4 complete — performance & polish layer finished; platform at 100%.

---

### Standard Weekly Cadence (Every Week)

| Day | Activity | Duration |
|---|---|---|
| Thu | **Review:** Peer review of week's diffs | 2h |
| Fri AM | **QA:** Run available tests (no `--parallel`), lint (`pint`), `php -l` | 2h |
| Fri PM | **R&D:** Investigate blockers / spike next week's unknowns | 2h |
| Fri EOD | **Docs:** Update `PERFORMANCE_AND_ROADMAP.md` §4 + `CHANGELOG.md` | 1h |

---

## 6. Recommendations (in order)

1. **Start Priority 4 performance work:** Redis caching + DB indexes + eager loading (highest impact on kanban/dashboard).
2. **Add Health Check endpoint** (Pending Priority 3) to make Pulse/Telescope monitoring actionable.
3. **Implement cost/budget guard + structured output validation** (Priority 2 pending) before production rollout.
4. **Run tests without `--parallel`** to avoid OOM kills.
5. **Add OpenAPI/Swagger docs** for the 40+ existing endpoints.

---

## 7. Maintenance Rule (AGENTS.md)

> Every commit that introduces a meaningful change (fix, feature, refactor, config change, performance change) **must** update `PERFORMANCE_AND_ROADMAP.md` and `CHANGELOG.md` before the commit is created.  
> - Adjust completion percentages in Section 4 to reflect the new state.  
> - Add new known issues or mark resolved ones in Section 3.  
> - Link each entry to the specific file path and line number where applicable.  
> - Follow [Keep a Changelog](https://keepachangelog.com/) standards for `CHANGELOG.md`.
