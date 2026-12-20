<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available. In this project PHP runs inside the `sima-test` container, so use:

```sh
docker compose -f docker-compose.dev.yml --profile app --profile test --profile db --profile cache exec sima-test php -v
docker compose -f docker-compose.dev.yml --profile app --profile test --profile db --profile cache exec sima-test composer -V
```

Do not rely on a host-local `php` binary — it is not installed in this environment. Prefix any `php artisan` / `php` invocation with the compose exec above (e.g. `docker compose -f docker-compose.dev.yml --profile app --profile test --profile db --profile cache exec sima-test php artisan migrate --force`).

For convenience, a `Makefile` is provided at the project root:

```sh
make art <artisan-command>   # e.g. make art migrate --force
make art test                # shorthand for php artisan test
make test <path>             # e.g. make test tests/Unit/PromptBuilderTest.php
make shell                   # open a sh session in sima-test
make up                      # start dev stack (app, test, db, cache)
make down                    # stop dev stack
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.

## Changelog Rules

- Maintain a `CHANGELOG.md` at the project root following [Keep a Changelog](https://keepachangelog.com/) standards (https://keepachangelog.com/en/1.1.0/).
- Every meaningful change (fix, feature, refactor, config change) must have a changelog entry under the appropriate `[Unreleased]` or version section.
- Use these section headers: `### Added`, `### Changed`, `### Deprecated`, `### Removed`, `### Fixed`, `### Security`.
- Link each entry to the specific file path and line number where applicable.
- Format version sections as `## [X.Y.Z] - YYYY-MM-DD`.
- Include an `[Unreleased]` section at the top for changes not yet released.
- Changelog entries must describe both the "what" and the "why", including the root cause for fixes.
## Project Roadmap & WBS

**Before starting any AI-related work, read `ROADMAP.md`** (at project root) and `docs/WBS.md` for the active plan, current phase, and completed tasks to avoid duplicating work.

- Full plan: `.kilo/plans/1795263574905-hybrid-ai-migration-plan.md`
- Roadmap: `ROADMAP.md`
- Internal WBS: `docs/WBS.md` (synced with client WBS)
- Client WBS: `docs/WBS_CLIENT.md`
- Timeline: `docs/TIMELINE.md`
- AI-related changes must follow the roadmap's phase status and avoid rework already specified in the plan.

## Network Topology (Optional)

This project supports a split deployment where the **application server** may not have direct internet access, while a **workstation/PC** does. Two optional `.env` variables configure this:

| Variable | Purpose | Example |
|----------|---------|---------|
| `WORKSTATION_HOST` | Hostname/IP of the machine with internet access (used for reverse tunnels, browser automation, external API calls) | `WORKSTATION_HOST=workstation.local` |
| `SERVER_HOST` | Hostname/IP of the application server (where Docker containers run) | `SERVER_HOST=server.local` |

**Usage:**
- When `WORKSTATION_HOST` is set, reverse tunnels and port forwards target that host
- When `SERVER_HOST` is set, iptables rules and Docker networking bind to that interface
- Both are **optional** — if unset, defaults to `localhost` / container networking
- All IPs are resolved from these variables; **no hardcoded IPs in code or docs**

**Example `.env`:**
```env
# Optional: Split deployment (server without internet + workstation with internet)
WORKSTATION_HOST=workstation.local
SERVER_HOST=server.local

# JobVision token (set via: php artisan jobvision:set-token)
JOBVISION_ACCESS_TOKEN=
JOBVISION_REFRESH_TOKEN=
JOBVISION_PAGE_SIZE=100
```

**Typical flow when server lacks internet:**
1. Workstation runs browser/VNC for OAuth token retrieval
2. Reverse tunnel: `WORKSTATION_HOST:8888` → `SERVER_HOST:8889`
3. Port forward: `SERVER_HOST:8089` → `WORKSTATION_HOST:8080`
4. Scheduler on workstation calls external APIs (JobVision) using its internet
5. Results stored in shared Redis/DB accessible by server containers

## Egress & Proxy Policy (always)

- Images must never bake proxy settings. Build-time proxies go only through BuildKit build args (see `Dockerfile.dev`), never `ENV`.
- Runtime egress is per service and opt-in via `.env`: `APP_*_PROXY`, `WORKER_*_PROXY`, `SCHEDULER_*_PROXY`, `TEST_*_PROXY`, `ADAPTER_*_PROXY` (`HTTP`/`HTTPS`/`ALL`). Empty = direct.
- `INTERNAL_NO_PROXY` always excludes Docker-internal hostnames so a proxy never intercepts service-to-service calls.
- Optional egress layer: tracked `docker-compose.egress.yml` adds per-service proxy env and an `egress` gateway (`docker/egress/`, reachable as `http://egress:3128`). Layer it with `docker compose -f docker-compose.yml -f docker-compose.egress.yml --profile egress up -d egress`, or set `COMPOSE_FILE=docker-compose.yml:docker-compose.egress.yml` in `.env`. Configure `EGRESS_UPSTREAM` (`http`/`socks5`/`socks5h`) and optional `EGRESS_ALLOW` host allowlist. Services may use different proxies/gateways (e.g. Telegram proxy, company VPN) by changing their `*_PROXY` values.
- Cross the host-loopback boundary only in egress/gateway configuration, never in app images or ad-hoc bridge-IP bindings. Containers have no direct external DNS; use `socks5h` so the upstream proxy resolves hostnames.
- **Working OpenRouter egress (this deployment):** server has no direct internet / DNS 53 blocked. Egress goes through an SSH reverse tunnel: workstation `10.1.14.95` runs `ssh -N -R 18888:localhost:8888 -f aiadmin@10.1.170.43` (workstation `8888` is an OpenRouter proxy via `ssh -L 8888:127.0.0.1:25491 -p 443 hamid@ssh.adlr.ir`). This server runs an egress HTTP proxy on `0.0.0.0:3128` chaining to `EGRESS_UPSTREAM=http://127.0.0.1:18888`. The adapter uses `HTTP(S)_PROXY=http://172.20.0.1:3128` with `INTERNAL_NO_PROXY` including `172.20.0.1` so service-to-service calls bypass the proxy. `.env`: `ADAPTER_*_PROXY=http://172.20.0.1:3128`, `EGRESS_UPSTREAM=http://127.0.0.1:18888`, `EGRESS_ALLOW=openrouter.ai,api.openrouter.ai`.
- **Tunnel watchdog:** `scripts/tunnel-watchdog.sh` verifies `18888` tunnel + `3128` proxy + `3128 → OpenRouter` reachability. Run via root cron `* * * * *`; it can only detect and report (logs to stderr), not restart — the workstation-side SSH client must be restarted manually when it drops.

## Agent Response Style (always)

- Always answer in English.
- Concise, bullet-style; full-sentence prose not required.

## Commit Policy (always)

- Every change (code, config, docs, tests) must be committed; never leave a task with uncommitted changes.
- Exception: when the user explicitly asks to hold commits for review, report that changes are uncommitted and wait for approval before committing.

## Blackbox E2E Testing (Playwright + Docker)

- Harness: `blackbox-tests/sima-blackbox-tests/` — Playwright 1.66.0 + Chromium in local image `sima-blackbox-tests:local`, built from local `python:3.12-slim` + Node 22.24.0.
- No host Node/npm/Chromium needed; browser runs headless in Docker (`network_mode: host`).
- Build: `make e2e-build` or `docker build --allow network.host --network host -t sima-blackbox-tests:local blackbox-tests/sima-blackbox-tests`
- Run: `make e2e` or `docker compose -f blackbox-tests/sima-blackbox-tests/docker-compose.yml run --rm e2e` (app must serve `127.0.0.1:8089`)
- Override target: `BASE_URL=...` (compose env), e.g. `make e2e BASE_URL=http://127.0.0.1:8089`
- Network constraints (critical): Docker daemon cannot reach registries, containers have no DNS/direct egress, host egress is `socks5h://127.0.0.1:1080` only. Build steps use `with_proxy.sh` + `proxy_bridge.py` (HTTP→SOCKS bridge on `127.0.0.1:18080`). apt uses `mirror.leaseweb.com` (deb.debian.org unreachable); Chromium downloads use `PLAYWRIGHT_DOWNLOAD_HOST=https://cdn.npmmirror.com/binaries/playwright` (cdn.playwright.dev geo-blocked). Re-test reachability before changing.
- Mounts: `tests/` + `playwright.config.ts` read-only, `test-results/` + `playwright-report/` writable; `node_modules` and browsers come from the image (no host install).
- Artifacts: `test-results/run/` (screenshots/videos/traces on failure), `playwright-report/html/` (HTML report)
- Add specs: `blackbox-tests/sima-blackbox-tests/tests/*.spec.ts`
- `@playwright/test` version in `package.json` is pinned; bumping it requires rebuilding the image (`make e2e-build`) so browser revision stays in sync.
- OTP login is automated in `tests/chat.spec.ts` using the dev code `123456` for `+989121234567` (creates a local user; `APP_ENV=local` only).
- Chat spec sends an FAQ-backed prompt (`what is the chat endpoint`) because the upstream LLM is unreachable from this server: `sima-mimo-adapter` has no outbound DNS, and OpenRouter returns `403 Access denied by security policy` through the host SOCKS proxy. The spec verifies OTP login, SSE request/response, and rendered reply without depending on the LLM.

</laravel-boost-guidelines>
