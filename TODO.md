# 1st rule

* follow and respect @airules

---

## TODO List — SIMA Project

### 🔴 Priority 1: Critical (Fix Immediately)

1. **Add missing route files** ✅ Done
   - Created `app/Http/routes/ai.php` with health check and chat endpoints
   - Created `app/Http/routes/hr.php` with HR management endpoints
   - Both auto-loaded via `bootstrap/app.php` `withRouting()` configuration

2. **Fix duplicated methods in `User.php`**
   - Remove custom `hasRole()` and `hasPermission()` methods (Spatie trait provides them)

3. **Fix artisan entry point**
   - Remove non-existent bootstrap includes (`session.php`, `controller.php`, `event.php`, etc.)
   - Keep only Laravel standard bootstraps

4. **Fix SSE Handler reference**
   - Update `SseStreamingController.php` to use correct path: `App\Services\AI\Streaming\SSEHandler`

---

### 🟠 Priority 2: High (Security & Stability)

5. **Implement Rate Limiting**
   - Add rate limiting middleware to all RBAC/HR endpoints
   - Configure per-endpoint limits in `app/Http/Kernel.php`

6. **Add Form Request Validation**
   - Create dedicated validation classes for `CandidatesController`
   - Replace manual array parameter handling with Form Requests

7. **Fix SearchServiceProvider Registration**
   - Register `SearchServiceProvider` in `bootstrap/providers.php`
   - Ensure Elasticsearch adapter is properly configured

8. **Create RBAC Seeder**
   - Create `database/seeders/RBACSeeder.php`
   - Seed initial roles: `admin`, `recruiter`, `hr_manager`, `viewer`
   - Seed base permissions for each role

9. **Implement SSE Streaming Guard Rails (Priority #high)**
   - **Layer 1 — Request Validation** (`StreamGuardMiddleware::validateRequest`)
     - Model whitelist (youse, cohere/north-mini-code:free)
     - Max 50 messages, max 10 tools per request
     - Reject before stream opens → normal 422 response
   - **Layer 2 — Rate Limiting** (`StreamGuardMiddleware::rateLimit`)
     - Concurrent stream limit per user/IP (default: 3)
     - Per-minute request limit (default: 10/min)
     - Laravel RateLimiter keyed by user ID or IP
   - **Layer 3 — Stream Timeout** (`StreamTimeout::enforce`)
     - Hard deadline on SSE generator (default: 55s < nginx 60s timeout)
     - Yields `error` event on timeout instead of raw 504
   - **Files**: `app/Modules/Chat/Http/Middleware/StreamGuardMiddleware.php`, `app/Modules/Chat/Services/StreamTimeout.php`, `app/Modules/Chat/Http/Controllers/ChatController.php`

10. **Add Circuit Breaker Layer (Priority #high)**
    - Replace raw HTTP client in `MimoAdapterChatProvider` with Prism
    - Built-in retry + circuit breaker on 429/5xx responses
    - Short-circuit after N consecutive failures per model

11. **Add Language Detection Layer (Priority #high)**
    - Detect message language (Persian/English) via LLPhant
    - Enforce allowed languages; return 422 on unsupported

12. **Add Security Categorization Layer (Priority #high)**
    - LLPhant moderation chain: prompt injection, PII detection, toxicity flag
    - Block high-risk prompts before reaching LLM

13. **Add Human/Static Answer Fallback Layer (Priority #high)**
    - Pre-check against FAQ/knowledge base before LLM call
    - Return static answer if matched; skip LLM entirely

14. **Add Queue/Async Layer for Long Tools (Priority #high)**
    - Offload slow tools (e.g. candidate screening) to queue
    - Stream `tool_queued` SSE event; client polls job result endpoint

15. **Add Cost/Budget Guard Layer (Priority #high)**
    - Track tokens per user per day
    - Hard daily limit; reject stream if budget exceeded

16. **Add Structured Output Validation Layer (Priority #high)**
    - Validate LLM/tool output against JSON schema before yielding
    - Yield `error` event on schema mismatch

---

### 🟡 Priority 3: Medium (Functionality)

9. **Implement Crawler Controllers**
   - Implement `JobVisionCrawler`, `JobinjaCrawler`, `LinkedinCrawler`
   - Connect to actual crawler APIs/services
   - Add error handling and retry logic

10. **Add API Response Standardization**
    - Create `ApiResponse` class with `success()`, `error()`, `paginate()` methods
    - Update all controllers to use standardized responses

11. **Add API Versioning**
    - Prefix all routes with `/api/v1/`
    - Create versioned route groups

12. **Create Health Check Endpoint**
    - Aggregate status of database, Elasticsearch, LLM adapter
    - Return 200/503 based on health

---

### 🟢 Priority 4: Low (Performance & Polish)

13. **Add Caching Layer**
    - Redis cache for frequently accessed data
    - Cache search results (TTL: 5-15 min)
    - Cache RBAC permissions/roles (TTL: 1 hour)
    - Cache HR organizational structure

14. **Optimize Database Queries**
    - Add eager loading in repositories (`with('notes')`)
    - Implement proper pagination at query level
    - Add database indexes for frequently filtered fields

15. **Add Laravel Events**
    - `CandidateStatusChanged`
    - `JobCrawled`
    - `PermissionUpdated`
    - `DepartmentReorganized`

16. **Add Queue Integration**
    - Horizon for queue monitoring
    - Queued email notifications
    - Queued crawler tasks
    - Queued search index updates

17. **Add API Documentation**
    - OpenAPI/Swagger spec
    - Document all endpoints with examples

18. **Add Security Headers**
    - X-Content-Type-Options: nosniff
    - X-Frame-Options: DENY
    - Content-Security-Policy
    - Add middleware in `app/Http/Middleware`

---

## Notes

- Start with Priority 1 issues to fix broken functionality
- Priority 2 items are critical for production readiness
- Priority 3 and 4 can be addressed incrementally
- Document each fix with tests before moving to next priority
