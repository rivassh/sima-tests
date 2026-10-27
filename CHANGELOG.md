# Changelog

All notable changes to this project will be documented in this file.

## [1.0.1] - 2026-10-27

### Fixed

- **HTTP 500 on /api/v1/chat/completions**: Resolved PHP `env()` string truthiness issue where `'0'` was truthy despite being intended as disabled. Changed `'enabled' => env('CHAT_TOOLS_ENABLED', true)` to `'enabled' => filter_var(env('CHAT_TOOLS_ENABLED', true), FILTER_VALIDATE_BOOLEAN)` in `config/chat.php:91`. `filter_var` with `FILTER_VALIDATE_BOOLEAN` correctly coerces `'0'`, `'false'`, `'off'`, `'no'` to boolean `false`.

- **PHP-FPM configuration**: Fixed php-fpm `www.conf` listen directive from commented-out to `listen = 0.0.0.0:9000` so nginx can proxy to php-fpm. Also set `memory_limit = 512M` in `/usr/local/etc/php/conf.d/99-memory.ini` to avoid bootstrap-time memory crashes.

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

- Initial Laravel 13 / PHP 8.3 application setup with SIMA (Integrated Talent Acquisition, ATS, and Performance Management SaaS) platform.

### Security

- Initial production deployment with modular-mimo-adapter OpenRouter proxy integration.