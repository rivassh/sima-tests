# 1st rule

* follow and respect @airules

---

# my todo :
## asap
✅ هر چت جدیدی که در صفحه /chat شروع می شه یه آدرس unic به  url مرورگر اخهتصاص داده بشه و در history هم قابل back و forward  باشه

## others
چه مانیتورینگ هایی برای این پروژه پیشنهاد می کنی؟


## TODO List — ســـیــمـا Project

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

5. **Implement Rate Limiting** ✅ Done
    - Created `app/Http/Middleware/RateLimitMiddleware.php` with per-minute + per-hour limits
    - Registered as `rateLimit` alias in `bootstrap/app.php`
    - Applied to HR (`/api/v1/hr/*`), RBAC (`/api/v1/rbac/*`), and Search (`/api/v1/search/*`) route groups

6. **Add Form Request Validation** ✅ Done
    - Created `app/Http/Requests/IndexCandidatesRequest.php` with search/status/source/per_page/page rules
    - Replaced manual `$request->input()` calls in `CandidateController::index()` with `$request->validated()`

7. **Fix SearchServiceProvider Registration** ✅ Done
    - Already registered in `bootstrap/providers.php`
    - Elasticsearch adapter properly configured

8. **Create RBAC Seeder** ✅ Done
    - `database/seeders/RBACSeeder.php` already existed with roles: admin, recruiter, hiring_manager, auditor
    - `database/seeders/DatabaseSeeder.php` updated to call RBACSeeder and seed default admin user

9. **Implement SSE Streaming Guard Rails** ✅ Done (Phase 3)
    - All 8 layers implemented in Phase 3

10. **Add Circuit Breaker Layer** ✅ Done (L4 - Phase 3)
11. **Add Language Detection Layer** ✅ Done (L5 - Phase 3)
12. **Add Security Categorization Layer** ✅ Done (L6 - Phase 3)
13. **Add Human/Static Answer Fallback Layer** ✅ Done (L7 - Phase 3)
14. **Add Queue/Async Layer for Long Tools** ✅ Done (L8 - Phase 3)

15. **Add Cost/Budget Guard Layer** - Pending
    - Track tokens per user per day
    - Hard daily limit; reject stream if budget exceeded

16. **Add Structured Output Validation Layer** - Pending
    - Validate LLM/tool output against JSON schema before yielding
    - Yield `error` event on schema mismatch

17. **Enforce permissions on JobVision chat endpoints** - Pending
    - `POST /api/v1/chat/jobvision/token` must require `admin.jobvision.token` permission
    - `POST /api/v1/chat/collect` must require `hr.candidates.collect` permission
    - Currently any authenticated user can access both endpoints

---

### 🟡 Priority 3: Medium (Functionality)

9. **Implement Crawler Controllers**
   - Implement `JobVisionCrawler`, `JobinjaCrawler`, `LinkedinCrawler`
   - Connect to actual crawler APIs/services
   - Add error handling and retry logic

10. **Add API Response Standardization**
    - Create `ApiResponse` class with `success()`, `error()`, `paginate()` methods
    - Update all controllers to use standardized responses

11. **Add `HasFactory` to chat models** - Pending
    - `ChatConversation` and `ChatMessage` models are missing `HasFactory` trait
    - This prevents model factory-based testing and seeding

12. **Frontend work** - Pending
    - Remaining frontend tasks from BDD test scenario implementation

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

### 🟡 Priority 3: Medium (Functionality) - CONTINUED

19. **Expand Candidate Database for HPHT/High-Pressure Skills**
    - Seed 100+ candidates with diverse mechanical engineering skills
    - Include HPHT (High Pressure High Temperature) specialists
    - Add SolidWorks/CATIA, High-Pressure Piping, FEA, Metallurgy skills
    - Run: `php seed_candidates3.php` to populate

20. **Add Chat History Persistence per User**
    - Store chat history in localStorage keyed by user ID
    - Users can revisit previous conversations
    - Implement in Chatbot.vue and other chat components
    - Support multiple users (mobile-only auth, OTP as future TODO)
    - Partially done for the web chat: conversations are persisted in
      `localStorage` under `sima_chat_<chatId>` and restored from the
      `/chat/{chatId}` URL (see `resources/views/chat.blade.php`). Remaining:
      key storage by user id, revisit older conversations from a list UI
      (`/chat/history`), and cross-device sync via the server.

21. **Add Mobile-Only Authentication (OTP as Future TODO)**
    - Phone number login without OTP initially
    - OTP verification marked as future TODO item
    - Associate chat history with user identity

---
> Token click → hidden modal with token capture + auto-retry original request
> Locate chips in the active chat surface (search `resources/views/**/*.vue`, `legacy/cchat/resources/js/components/Chatbot.vue`, or any chip buttons wired to `JobVisionTokenExpiredException`). This entry intercepts an EXISTING chip click so that instead of immediately sending a chat response to the user, it opens a small modal overlay over the current window, lets the user paste/type a fresh token (`har`, `curl`, or raw string), validates in real time against JobVision (200 → green checkmark + close; anything else keeps the modal open with red error text), then re-dispatches the original request that the chip triggered so it picks up the new token silently. Goal: one user click restores the in-flight operation without opening a whole new chat.
> Callers to touch: wherever the chip's event handler currently issues an HTTP call to JobVision — route it through a token-aware request wrapper so the refresh flow is uniform (reuse `JobVisionApiClient::requestWithFreshToken` pattern or equivalent).
> Tests: feature test asserting (a) clicking the chip opens a centered modal, (b) invalid input keeps the modal open with inline error, (c) valid input shows green checkmark and dismisses, (d) post-close the underlying HTTP request succeeds with the new token.

> Token-expired popup → prompt for new token → real-time verification → green confirm & close → silently retry original request
> Locate where the chat frontend consumes `token_expired: true` from `ChatController::collectJobVisionData()` (search `resources/views/**/*.blade.php`, Vue components, or missing handlers); the popup must be a small inline overlay, never a full page redirect or a brand-new conversation.
> Behavior: popup auto-appears when the server returns `token_expired: true`; the "Refresh Token" button reveals a prompt listing supported inputs (`har`, `curl`, raw token). Real-time validation per keystroke: 200 → green confirmation ("توکن جدید با موفقیت تأیید شد") and closes; failure → stays open with red error text. On successful close, silently replay the *exact same failed request* (same jobPostId / application IDs / pagination state) with the new token; if the replay succeeds, no further visible action is needed — the caller already saw success. If the original request actually succeeded after the refresh, just close the popup silently. Goal: never leaves the existing conversation to fix the token.
> Acceptance: retry path is identical to the prior request (verify by signature); popup only appears when `token_expired === true`; green message shown on the success path; if the request succeeds after refresh, the popup self-corrects without extra UI noise.
> Tests: feature test simulating `token_expired: true` → assert popup state transitions (hidden → visible → closed with success message) and the HTTP sequence includes one request bearing the replacement token.

> Background proactive token refresh loop in queue worker / scheduler
> Implement a recurring background ticker (default interval 5 min, configurable in `config/services.php`) that every tick checks remaining lifetime via `CacheJobVisionTokenRepository::getTokenRemainingTime()`. Only proactively renew when remaining time < threshold (default 5 min) — do not make any live JobVision HTTP call during the silent tick, only local expiry math.
> Renewal source: pull the configured/env fallback token through `getCurrentToken()` and persist it via `setToken()`; log a warning if a live 401/403 follows the stored-value refresh attempt. Goal: proactive renewal removes the expired-token popup entirely from normal sessions whenever the token is admin-provisioned (via env or `php artisan jobvision:set-token`), giving zero-friction continuity across queue ticks and process restarts.
> Acceptance: a process running N+1 minutes triggers at least one live JobVision HTTP call with the freshly renewed token; deleting `JOBVISION_AUTH_TOKEN` does NOT break the chatbot because the loop recovers via the env fallback; unit test verifies early-fire prevention at the threshold boundary and only invokes the config-source setter when the cached value is null or already expired.
> Tests: inject a fake repository whose remaining time slowly decreases; assert renewal fires exactly at the threshold boundary, never earlier, and only writes via the configured fallback path when the cached value is null or already expired.

## Notes

- Start with Priority 1 issues to fix broken functionality
- Priority 2 items are critical for production readiness
- Priority 3 and 4 can be addressed incrementally
- Document each fix with tests before moving to next priority
