<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available. In this project PHP runs inside the `sima-app` container, so use:

```sh
docker compose exec sima-app php -v
docker compose exec sima-app composer -V
```

Do not rely on a host-local `php` binary — it is not installed in this environment. Prefix any `php artisan` / `php` invocation with `docker compose exec sima-app` (e.g. `docker compose exec sima-app php artisan migrate --force`).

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

## Performance & Roadmap Update Rule (Pre-Commit)

Every commit that introduces a meaningful change (fix, feature, refactor, config change, or performance change) **must** update both of the following files before the commit is created:

1. `PERFORMANCE_AND_ROADMAP.md` — adjust completion percentages in Section 4 to reflect the new state; add new known issues or mark resolved ones in Section 3; link each entry to the specific file path and line number where applicable.
2. `CHANGELOG.md` — follow the Changelog Rules above (Keep a Changelog standards, `[Unreleased]` section, `### Added` / `### Changed` / `### Fixed` / etc., file path + line links, what + why + root cause).

Failure to update these files blocks the commit.
</laravel-boost-guidelines>
