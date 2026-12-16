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

</laravel-boost-guidelines>
