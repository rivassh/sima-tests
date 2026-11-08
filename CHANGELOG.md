# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Added

- Added LinkedIn SDUI extraction pipeline (Phases 1-4 of LinkedIn Data Extraction Plan): shared interfaces (`SearchClientInterface`, `SearchResultRepositoryInterface`, `NormalizerInterface`), `AliasChainTrait` for alias-chain probing, `LinkedInSDUIClient` (POST server-request + SSE stream parsing), `LinkedInResponseNormalizer` (SDUI fields → SIMA canonical shape), `LinkedInCollectionService` (fetch → normalize → upsert by `(external_id, source_key)`), and `linkedin:collect` console command. Configuration block added to `config/services.php` with env-driven `LINKEDIN_LI_AT` and `LINKEDIN_CSRF_TOKEN`. Never logs or commits `li_at` or auth headers. Files: [SearchClientInterface.php](app/Services/Talent/Crawlers/Interfaces/SearchClientInterface.php), [SearchResultRepositoryInterface.php](app/Services/Talent/Crawlers/Interfaces/SearchResultRepositoryInterface.php), [NormalizerInterface.php](app/Services/Chat/Parsers/Normalizers/NormalizerInterface.php), [AliasChainTrait.php](app/Services/Chat/Parsers/Normalizers/AliasChainTrait.php), [LinkedInSDUIClient.php](app/Services/Talent/Crawlers/LinkedIn/LinkedInSDUIClient.php), [LinkedInResponseNormalizer.php](app/Services/Chat/Parsers/Normalizers/LinkedInResponseNormalizer.php), [LinkedInCollectionService.php](app/Services/Talent/Crawlers/LinkedIn/LinkedInCollectionService.php), [LinkedInCollectCommand.php](app/Console/Commands/LinkedInCollectCommand.php), [services.php](config/services.php#linkedin).

- Added an offline, non-persistent LinkedIn profile JSON preview adapter with field provenance and synthetic tests; it does not read HAR files or alter JobVision mappings in [LinkedInProfileJsonAdapter.php](app/Services/Talent/Imports/LinkedInProfileJsonAdapter.php).
- Added behavioral Playwright coverage for chat Markdown formatting, unsafe HTML/URL sanitization, and escaped-text fallbacks when either CDN dependency is unavailable in [chat-markdown-rendering.spec.ts](tests/e2e/tests/chat-markdown-rendering.spec.ts). Recorded the local stage result in [chat-markdown-rendering-stage-check.md](docs/chat-markdown-rendering-stage-check.md).

- Added live progress polling for JobVision data collection so users can answer "چقدر انجام شده و چقدر مونده" mid-run. Added `JobVisionProgressTracker` cache-backed snapshot (`jobvision.progress`), wired into `JobVisionCollectionService::collect()` after every page; new `GET /api/v1/chat/collect/status` endpoint returns `{current, total, remaining}`; chat UI polls every 1.5s and renders "d.current / d.total – d.remaining باقی مانده" inside the progress bubble. Files: [JobVisionProgressTracker.php](app/Services/Talent/Crawlers/JobVisionProgressTracker.php), [JobVisionCollectionService.php](app/Services/Talent/Crawlers/JobVisionCollectionService.php), [ChatController.php](app/Modules/Chat/Http/Controllers/ChatController.php:383), [JobVisionCrawlerServiceProvider.php](app/Providers/JobVisionCrawlerServiceProvider.php), [routes/ui/api.php](routes/ui/api.php:174), [chat.blade.php](resources/views/chat.blade.php:939-954).

### Fixed

- **False PII rejection on normal numeric chat content**: Dropped `/[0-9]{13,19}/` from `SecurityModerator::PII_PATTERNS`. This generic long-digit pattern rejected ordinary numeric text (phone prefixes, padded counts, hash-like sequences) as `pii_detected`; Iranian mobile numbers (`(\+?98|0)?9\d{9}`) remain correctly caught. Files: [SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php:35).

### Changed

- Replaced the Laravel starter README with ســـیــمـا-specific product, architecture, development, API, and testing guidance in [README.md](README.md#sima).

## [1.0.1] - 2026-10-27

### Fixed

- **HTTP 500 on /api/v1/chat/completions**: Resolved PHP `env()` string truthiness issue where `'0'` was truthy despite being intended as disabled. Changed `'enabled' => env('CHAT_TOOLS_ENABLED', true)` to `'enabled' => filter_var(env('CHAT_TOOLS_ENABLED', true), FILTER_VALIDATE_BOOLEAN)` in `config/chat.php:91`. `filter_var` with `FILTER_VALIDATE_BOOLEAN` correctly coerces `'0'`, `'false'`, `'off'`, `'no'` to boolean `false`.

- **PHP-FPM configuration**: Fixed php-fpm `www.conf` listen directive from commented-out to `listen = 0.0.0.0:9000` so nginx can proxy to php-fpm. Also set `memory_limit = 512M` in `/usr/local/etc/php/conf.d/99-memory.ini` to avoid bootstrap-time memory crashes.

- **TypeError on chat API error responses**: Root cause was that `abort(int, [array])` passed an array as `$message`, violating `HttpException::__construct()`'s string contract. Fixed in `app/Modules/Chat/Http/Middleware/StreamGuardMiddleware.php` (5 sites) and `app/Modules/Chat/Services/SecurityModerator.php` (1 site) so all error messages remain strings. Files: [StreamGuardMiddleware.php](app/Modules/Chat/Http/Middleware/StreamGuardMiddleware.php:62), [SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php:53).

- **False PII rejection on normal chat queries**: `PII_PATTERNS` third entry `'/[0-9]{5,10}/'` matched any 5–10 digit run — Persian numerals like هزار (`۰۰۰۰`) or میلیون tripped it on ordinary input. Restricted to `'/[0-9]{13,19}/'` so credit-card-like long numbers are still caught without false positives. Files: [SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php:37).

### Changed

- **Removed throttle middleware** from `/routes/ui/api.php` on the v1 chat completions route (`->middleware('throttle:chat_completions')` removed). The v2 group retains its throttle middleware.

- **Added `api.version` middleware alias** in `bootstrap/app.php` to resolve `BindingResolutionException` when using the string alias `'apiVersion'`.

- **Set `CHAT_TOOLS_ENABLED=0`** in production `.env` line 78 (confirmed via container exec) to disable tool auto-injection.

- **Removed redis from docker-compose.yml**: Commented out sima-redis service; set `CACHE_STORE=database` for app and worker, `CACHE_DRIVER=array` for sima-test.

### Added

- **Health endpoint** `/api/v1/health` confirmed returning 200 via nginx port 8015, confirming the nginx reverse proxy layer functions correctly while the backend produces 500 on `/api/v1/chat/completions`.

### Security

- **Disabled redis dependency** in production environment: With redis service removed from docker-compose.yml, set `SESSION_DRIVER=file` to avoid `Redis::connect()` failures when redis is unavailable.

## [1.0.0] - 2026-10-27

### Added

- Initial Laravel 13 / PHP 8.3 application setup with ســـیــمـا (Integrated Talent Acquisition, ATS, and Performance Management SaaS) platform.

### Security

- Initial production deployment with modular-mimo-adapter OpenRouter proxy integration.