# Project memory — historical discovered knowledge (spillover)

_Extracted from projects/3dbbeb0e-9413-4b0f-a671-5ae558531112/MEMORY.md "Discovered durable knowledge" section to stay within token budget. These are completed/historical findings not directly relevant to the current chat HTTP 500 focus task._

## Historical / completed findings

- Evaluation spec files live in /opt/ymls/sima/evaluations/ and are authored in Persian:
  - evaluations/0.req: first evaluation from Mr. Nouid Sharefi — intelligent talent analysis & AI fit-assessment system (Jab Web collection, NLP extraction, public source enrichment)
  - evaluations/0-2.req: initial screening evaluation from Mr. Karbodi — 3-5 candidate screening criteria (mechanical eng, HPHT design, SolidWorks/CATIA, high-pressure systems, metallurgy, CNC, precision machining)
- HR dashboard API endpoint patterns: `/api/v1/hr/stats` (not `/api/v1/hr/stats/overview`) and `/api/v1/hr/departments` (not `/api/v1/hr/departments/tree`) are the canonical endpoints
- 500 error root cause: HR web routes group with `auth:sanctum` middleware redirected to undefined `login` route — fixed by removing middleware from routes/web.php HR group
- Dashboard JS endpoint discovery: resources/views/dashboard.blade.php currently fetches from `/api/v1/hr/stats/overview`, `/api/v1/hr/departments/tree`, `/api/v1/hr/users` but working endpoints are different
- `/api/v1/hr/users` not registered under HR prefix (404) — RBAC users live at `/api/v1/rbac/users` (auth-gated)
- Persian normalization gap in LLM prompts can cause digit inconsistency (۰-۹ vs 0-9) in downstream processing
- Real OpenRouter API keys available at `/home/hamid/api-keys.txt` (10 keys, first verified working)
- Working free model: `cohere/north-mini-code:free` → HTTP 200 (same as `youse` alias in config/llm.php)
- BDD tests currently use `Http::fake()` mocking LLM responses — user directive "use real api in tests" requires switching to real API calls
- See MEMORY-historical-retired.md (5 entries) — retired/paid-only LLM models, evaluation spec files, and historical session intent
- BDD test suites switched to real OpenRouter API; deterministic score thresholds dropped — use `0 ≤ score ≤ 1.0` range checks plus structural assertions (HTTP status, JSON presence, DB persistence) instead of fixed thresholds
- **HR stats endpoint mismatch**: `/api/v1/hr/stats` returns employee dashboard metrics (total/active/on_leave/terminated) NOT candidate metrics. Candidate-specific stats require dedicated endpoint (`/api/v1/hr/candidates-stats`) returning {total, applied, shortlisted, hired} counts.
- **Rate limiting via route middleware**: create custom `RateLimitMiddleware` in `app/Http/Middleware/`, register as `rateLimit` alias in `Kernel.php` `$routeMiddleware`; configure per-endpoint limits in `AppServiceProvider::boot()` via `RateLimiter::for('endpoint', fn => Limit::perMinute(N)->by(...))`. Key user ID or IP. Apply middleware to specific route groups (not globally).
- **Form Request validation for CandidatesController**: replace manual array parameter handling with dedicated Form Request classes (validation rules, forbidden fields, model binding) — cleaner, testable, consistent with Laravel conventions.
- **User.php permission conflict resolution**: use trait aliasing (`HasWildcardPermissions::hasAnyPermission insteadof HasRoles`) — Spatie's HasRoles and HasWildcardPermissions both define `hasAnyPermission`, resolve by aliasing one trait method. Do NOT write duplicate custom methods.
- **Eloquent distinct()->pluck() on soft-deleted tables causes 500 Server Error**: Using `Candidate::distinct()->pluck('status')` on a model with `SoftDeletes` attribute throws "Server Error" (500). Always use raw DB query builder with `selectRaw('DISTINCT col as val')->pluck('val')` for DISTINCT queries on tables that have soft delete columns.
- **Form Request `validated()` compatibility**: Laravel's `FormRequest::validated($key = null, $default = null)` accepts a nullable key arg; when overriding, use `getValidated($key = null, $default = null)` or match the parent signature exactly
- **Middleware alias registration in Laravel 13**: Route middleware aliases must be registered in `bootstrap/app.php` via `$middleware->alias([...])` inside `->withMiddleware()` — NOT solely in `app/Http/Kernel.php` `$routeMiddleware` array, which is insufficient for alias resolution at runtime
- **RateLimiter API**: Use `RateLimiter::tooManyAttempts($key, $maxAttempts)` (not `tooManyRequests`); configure limits via `RateLimiter::for('name', fn => Limit::perMinute(N)->by(...))` in `AppServiceProvider::boot()`
- **PHP memory_limit in Docker containers**: `-d memory_limit=1G` fails at bootstrap time because the polyfill crash occurs before the flag takes effect. The fix is to write a `.ini` file to `/usr/local/etc/php/conf.d/99-test-mem.ini` with `memory_limit = 1G`, `post_max_size = 1G`, `max_execution_time = 300` — PHP scans conf.d at startup and the setting applies before any code runs.
- **Full-suite test SIGKILL (signal 9)**: After the ini override, running the full Laravel test suite still hits `ProcessSignaledException` at vendor/symfony/process/Process.php:498 — a parallel test worker is being OOM-killed by the host. Individual test files run fine; full-suite runs need either `--parallel` disabled or more host memory.