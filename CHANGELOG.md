# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- `scripts/deploy.sh` and `make deploy`: repeatable production deployment that ships the current commit to the live clone as an incremental git bundle (the server has no GitHub credentials), fast-forwards only, clears Laravel caches, health-checks `/`, `/chat`, and `/hr/dashboard`, scans for new log errors, warns about pending migrations, and rolls back on failure.
- Internal WBS `docs/WBS.md` synced with client-provided WBS `docs/WBS_CLIENT.md`.
- Project timeline `docs/TIMELINE.md` (18-week schedule).
- AGENTS.md updated to reference WBS_CLIENT and TIMELINE.
- Skeleton loader styles and replaced "بارگذاری می‌شود…" placeholders in `resources/views/dashboard.blade.php` for improved perceived performance.
- Multi-section interactive guidance in `resources/js/hr-tour.js` with per-section tours for dashboard, chat, profile, and landing pages; floating help button now available on all pages.
- Toggleable frontend mock layer `public/js/mockApi.js` that intercepts `/api/*` `fetch` calls and serves static fixtures from `public/mock/` with realistic latency. Opt-in only via `SIMA_USE_MOCKS` and force-disabled in production (`config/app.php` → `frontend_mocks_enabled`, wired in `resources/views/layouts/app.blade.php:68-73`) so fixtures are never served to real users by accident. Streaming/auth endpoints (`/chat/completions`, `/chat/collect`, sanctum, otp, login) pass through to the real backend so live chat SSE keeps working.
- Mock fixtures under `public/mock/` covering every WBS frontend section: `hr/*` (stats, departments, users, candidates, jobs, kanban search, personnel documents, form assignments, my-requests, inbox), `processmaker/*` (process list, my-form schema, verify-phone, draft/submit results), `chat/conversations.json`, `generative-ui/*` (dashboard schema + widget registry payloads), and `linkedin/sources.json` (crawler sources, sync logs, crawled profiles).
- New HR page `resources/views/hr/linkedin-sources.blade.php` (route `hr/linkedin-sources` in `routes/web.php:92`) rendering external-source status, sync logs, and crawled-profile table from the LinkedIn mock — satisfies WBS section 4.
- Mock layer wired globally via `resources/views/layouts/app.blade.php:68-73` so every Blade page renders populated UI without per-page rewrites; parameterized REST endpoints (e.g. `users/{id}`, `my-forms/{id}/submit`) mapped to representative fixtures with method-aware rules.
- Base load tests under `tests/Load/`: `SseLoadTest` measures SSE streaming throughput/latency via `App\Services\AI\Streaming\SSEHandler` with an in-memory LLM client, and `QueueLoadTest` measures sync queue dispatch+handle throughput plus the `/api/queue/health` contract. Run with `php vendor/bin/phpunit --configuration phpunit.xml tests/Load/`.
- Domain composite widgets under `resources/views/components/`: `candidate-card.blade.php` (CandidateCard), `candidate-table.blade.php` (CandidateTable), `job-card.blade.php` (JobCard), `assessment-form.blade.php` (AssessmentForm), and `kanban-column.blade.php` (KanbanColumn). Each is an anonymous Blade component using SIMA design tokens (`--sima-*` CSS variables), RTL-first layout, and status badges consistent with the HR candidate pipeline. Feature tests under `tests/Feature/*ComponentTest.php` cover rendering, truncation, empty states, and action columns (16 tests, 71 assertions).

### Changed
- Frontend mock layer is now opt-in (`SIMA_USE_MOCKS`, default false) and force-disabled in production via `config/app.php` → `frontend_mocks_enabled`, preventing fixture data from ever reaching real users under a misconfigured `APP_ENV`.

### Changed
- Exempted `/hr/dashboard` and dashboard data APIs from `ensureOtp` middleware in `app/Http/Middleware/EnsureOtpAuthenticated.php:25-42` so ordinary users can access the dashboard without OTP login. Added `// TODO: apply ACL` comment for future access control.
- Post-OTP-login redirect target changed to `/hr/dashboard` for all users (including admin) in `resources/views/chat.blade.php:1549`.
- Graceful 401/empty handling added to `fetchStats`, `fetchDepartments`, and `fetchEmployees` in `resources/views/dashboard.blade.php`.

### Fixed
- Restored the release-side `ChatQueryService` (`app/Modules/Chat/Services/ChatQueryService.php:98`): an earlier merge paired the 6-argument develop constructor with an 11-argument service-provider binding and controller calls (`resolveTools()`, `topicSlug`, `guestUuid`), so `/chat` failed with `Unknown named parameter $llmClassifier` after the provider interface fatal was cleared. The constructor, provider binding, and controller now come from the same branch.
- Fatal `Declaration of App\Modules\Chat\Adapters\MimoAdapterChatProvider::complete() ... must be compatible with ChatProviderInterface::complete()` on every request: the adapter was not updated when the interface added `?string $responseFormat = null` to `complete()` and `completeWithTools()`, so PHP aborted class loading. Both methods now accept the parameter and forward it as `response_format` using the same mapping as `MimoAdapterClient` (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:27`). Regression coverage in `tests/Unit/ChatProviderContractTest.php` asserts all adapters keep the interface parameter list.
- Dashboard sections no longer show bare "بارگذاری می‌شود…" text; skeleton loaders display during data fetch.
- Dashboard fetch functions now check `resp.ok` and show 401-aware empty states instead of silent failures.
- Fixed `App\Console\Kernel::commands()` calling undefined `loadAll()`, which errored on every `RefreshDatabase` test (blocked `task-wbs-070`-style suites). `load()` already registers `app/Console/Commands` into `kernelCommands`; `commands()` now returns `[]` (`app/Console/Kernel.php:49-53`).
