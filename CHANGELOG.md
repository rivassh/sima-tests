# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- Dockerized Playwright 1.66.0 blackbox-test harness in `blackbox-tests/sima-blackbox-tests/` (`Dockerfile`, `docker-compose.yml`, `playwright.config.ts`, `tests/smoke.spec.ts`): local `sima-blackbox-tests:local` image from `python:3.12-slim` + Node 22.24.0 + Chromium, host networking, code bind-mounted, `BASE_URL` override (default `http://127.0.0.1:8089`), plus `make e2e-build` / `make e2e` targets in `Makefile:22-33`. Works around this network's constraints: no registry/container DNS access, host egress only via `socks5h://127.0.0.1:1080` — `with_proxy.sh` + `proxy_bridge.py` bridge HTTP→SOCKS for build, apt uses `mirror.leaseweb.com` (deb.debian.org unreachable), Chromium downloads via `PLAYWRIGHT_DOWNLOAD_HOST=https://cdn.npmmirror.com/binaries/playwright` (cdn.playwright.dev geo-blocked). Enables headless browser testing without host Node/npm/Chromium.
- Chat E2E spec `blackbox-tests/sima-blackbox-tests/tests/chat.spec.ts`: automates the dev OTP login (`+989121234567` / `123456`), sends an FAQ-backed prompt, and asserts the streamed reply renders. It uses the static FAQ layer because the upstream LLM is unreachable from this server (no adapter egress; OpenRouter returns 403 via the only available proxy).
- Opt-in egress design: per-service `*_PROXY` variables in `docker-compose.yml` (empty = direct, so other developers are unaffected) plus an optional `egress` gateway service (`docker/egress/`) exposing an HTTP proxy on `http://egress:3128` that chains to `EGRESS_UPSTREAM` (`http`/`socks5`/`socks5h`) with an optional `EGRESS_ALLOW` host allowlist. Verified with a live 200 response through the host SOCKS proxy. Documented in `.env.example` and `AGENTS.md` (Egress & Proxy Policy).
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
- FAQ/static chat replies (`streamStaticResponse` in `app/Modules/Chat/Http/Controllers/ChatController.php:839-840`) sent a raw `data: [DONE]` frame, which is not valid JSON; the page's SSE parser (`resources/views/chat.blade.php:794`) threw "پاسخ جریانی سرور قابل‌خواندن نیست" and replaced the answer with an error. The done frame now mirrors the LLM stream shape (`{"message":"[DONE]"}` by `ChatQueryService`), so FAQ answers render normally.
- `Dockerfile.dev` baked `HTTP(S)_PROXY=http://localhost:8889` into every image built from it; inside a container that address has no listener, and Guzzle/libcurl routed Docker-internal calls (`mimo-adapter`) through it, causing 120s-per-attempt timeouts (six-minute user-facing hangs) while the adapter never received a request. Proxy ENV and apt proxy config were removed from the image; runtime egress is now opt-in per service from `.env` (`docker-compose.yml`, empty = direct) and `INTERNAL_NO_PROXY` protects service-to-service traffic. Build-time proxies are passed only as BuildKit build args.
- Restored the release-side `ChatQueryService` (`app/Modules/Chat/Services/ChatQueryService.php:98`): an earlier merge paired the 6-argument develop constructor with an 11-argument service-provider binding and controller calls (`resolveTools()`, `topicSlug`, `guestUuid`), so `/chat` failed with `Unknown named parameter $llmClassifier` after the provider interface fatal was cleared. The constructor, provider binding, and controller now come from the same branch.
- Fatal `Declaration of App\Modules\Chat\Adapters\MimoAdapterChatProvider::complete() ... must be compatible with ChatProviderInterface::complete()` on every request: the adapter was not updated when the interface added `?string $responseFormat = null` to `complete()` and `completeWithTools()`, so PHP aborted class loading. Both methods now accept the parameter and forward it as `response_format` using the same mapping as `MimoAdapterClient` (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:27`). Regression coverage in `tests/Unit/ChatProviderContractTest.php` asserts all adapters keep the interface parameter list.
- Dashboard sections no longer show bare "بارگذاری می‌شود…" text; skeleton loaders display during data fetch.
- Dashboard fetch functions now check `resp.ok` and show 401-aware empty states instead of silent failures.
