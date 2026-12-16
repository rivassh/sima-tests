# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- ICS calendar invite hardening for interviews (`GET /api/v1/hr/interviews/{id}/ics`, `app/Services/Talent/Scheduling/InterviewIcsService.php`): RFC 5545 line folding at 75 octets (UTF-8 safe), CR/LF normalization in escaped text, CN parameter quoting, omission of empty DESCRIPTION/LOCATION, null-candidate/interviewer/duration fallbacks (task-wbs-030).
- Candidate pipeline Kanban board endpoint `GET /api/v1/hr/candidates/kanban` (`app/Modules/HR/Http/Controllers/API/CandidateController.php:270`, route `routes/ui/api.php:121`): groups candidates by canonical `CandidatePipeline` stage with labels, order, counts, optional `job_post_id` filter and `include_rejected`; archived candidates excluded by default. Route registered before `candidates/{id}` so it is not shadowed (task-wbs-025).
- Candidate stage-history endpoint `GET /api/v1/hr/candidates/{id}/stage-history` registered in `routes/ui/api.php` (previously only in the HR module route file, which is never loaded because `HRServiceProvider` is not registered), returning current stage, pipeline stages, and transition history (task-wbs-024 follow-up).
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

### Changed
- Frontend mock layer is now opt-in (`SIMA_USE_MOCKS`, default false) and force-disabled in production via `config/app.php` → `frontend_mocks_enabled`, preventing fixture data from ever reaching real users under a misconfigured `APP_ENV`.

### Changed
- Exempted `/hr/dashboard` and dashboard data APIs from `ensureOtp` middleware in `app/Http/Middleware/EnsureOtpAuthenticated.php:25-42` so ordinary users can access the dashboard without OTP login. Added `// TODO: apply ACL` comment for future access control.
- Post-OTP-login redirect target changed to `/hr/dashboard` for all users (including admin) in `resources/views/chat.blade.php:1549`.
- Graceful 401/empty handling added to `fetchStats`, `fetchDepartments`, and `fetchEmployees` in `resources/views/dashboard.blade.php`.

### Fixed
- `Candidate::transitionTo()` (`app/Models/Candidate.php:145`) set the new status in memory but never saved it, so pipeline transitions were lost on reload; now persists via `save()` before recording stage history. Was masked by the `Kernel::loadAll()` boot bug below.
- Console kernel boot fatal: `app/Console/Kernel.php:53` called undefined `loadAll()`; `commands()` now uses `load()` + `parent::commands() ?? []`. This pre-existing bug blocked all Feature tests.
- `CandidateKanbanTest` fixes: `sort()` returns bool (compare against sorted copy) and job-post filter test now creates real `JobPost` rows for the FK constraint; `CandidateStageHistoryTest` helper now sets required `external_id` and casts `changedBy` to string.
- Restored the release-side `ChatQueryService` (`app/Modules/Chat/Services/ChatQueryService.php:98`): an earlier merge paired the 6-argument develop constructor with an 11-argument service-provider binding and controller calls (`resolveTools()`, `topicSlug`, `guestUuid`), so `/chat` failed with `Unknown named parameter $llmClassifier` after the provider interface fatal was cleared. The constructor, provider binding, and controller now come from the same branch.
- Fatal `Declaration of App\Modules\Chat\Adapters\MimoAdapterChatProvider::complete() ... must be compatible with ChatProviderInterface::complete()` on every request: the adapter was not updated when the interface added `?string $responseFormat = null` to `complete()` and `completeWithTools()`, so PHP aborted class loading. Both methods now accept the parameter and forward it as `response_format` using the same mapping as `MimoAdapterClient` (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:27`). Regression coverage in `tests/Unit/ChatProviderContractTest.php` asserts all adapters keep the interface parameter list.
- Dashboard sections no longer show bare "بارگذاری می‌شود…" text; skeleton loaders display during data fetch.
- Dashboard fetch functions now check `resp.ok` and show 401-aware empty states instead of silent failures.
