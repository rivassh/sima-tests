# Plan: merge sima-dev as release-3.0.0 onto ../sima main; make sima.adlr.ir work

## Goal
Create branch `release-3.0.0` in `/home/hamid/sima-dev` at `main`, push it, merge it into `/home/hamid/sima` branch `main` (true `--no-ff`), and verify `sima.adlr.ir` serves locally via docker-compose (server deploy later once `deploy/.env` is configured).

## Facts (verified)
- `sima-dev`: on `bugfix/post-release-2.0.0` (HEAD `75d384a`); local `main` = `origin/main` = `ab51050` ("repair auth"); `services/modular-mimo-adapter` submodule modified-but-uncommitted; `.env` is gitignored (`APP_URL=https://dev2.sima.adlr.ir`); diverges from `origin/main` by 417 files / ~63k lines.
- `../sima`: on `main` at `ab51050`, clean; `.env` `APP_URL=http://sima.adlr.ir`; `nginx/default.conf:3` `server_name sima.adlr.ir _;`.
- `release-3.0.0` branch does NOT exist locally or on fetched remotes.
- Deploy: `deploy/deploy.sh` → Ansible `deploy/deploy.yml`; syncs to `/opt/ymls/sima` on `SIMA_HOST`; requires server-side `.env` and `services/modular-mimo-adapter/api-keys.txt`; uses `docker-compose.yml` + `deploy/docker-compose.deploy.yml` (profile `sima-core`) on external network `SIMA_DOCKER_NETWORK` (default `sail`).
- `deploy/.env.example` vars: `SIMA_HOST`, `SIMA_USER`, `SIMA_SSH_PORT`, `SIMA_SSH_KEY`, `SIMA_PROJECT_PATH`, `SIMA_DOCKER_NETWORK`.
- CHANGELOG.md format: `[Unreleased]` → `### Changed`/`### Added`/`### Fixed`, each entry: bold summary, description, `Files: [path](path)` list.

## Decisions (confirmed with user)
1. `release-3.0.0` = `main` only (`ab51050`); current `bugfix/post-release-2.0.0` work EXCLUDED.
2. Merge `release-3.0.0` into `../sima/main` with `git merge --no-ff`; resolve conflicts if any (expected: same commit → "Already up to date", no-op).
3. `sima.adlr.ir`: verify locally first via docker-compose (`--profile app`, nginx port 8015); server deploy later via `deploy/deploy.sh` after `deploy/.env` (SIMA_HOST/SIMA_USER) and server-side `.env` + `api-keys.txt` are ready.
4. Push `release-3.0.0` to `sima-dev` origin; push updated `main` to `../sima` origin only after user reviews the merge.
5. Add `CHANGELOG.md` `[Unreleased]` entry (Keep a Changelog) referencing this merge.
6. No tag (out of scope; user did not request).

## Prerequisites (implementation agent to verify, not create)
- Docker daemon running; external network `sima-dev` exists (`docker network create sima-dev` if missing — `docker-compose.dev.yml` declares it `external: true`).
- Ports 8015 (nginx) and 8016 (app) free on host.
- `deploy/.env` created from `deploy/.env.example` with real `SIMA_HOST`/`SIMA_USER` (user-provided) — needed only for server deploy step, not local verify.
- Server-side: `/opt/ymls/sima/.env` exists with `APP_URL=http://sima.adlr.ir`; `services/modular-mimo-adapter/api-keys.txt` exists; external network `sail`/`SIMA_DOCKER_NETWORK` exists.

## Ordered tasks (implementation agent)

### A. Prepare sima-dev working tree
1. `git stash push -- services/modular-mimo-adapter` (stash the dirty submodule so `release-3.0.0` tree matches `main` exactly; pop back onto `bugfix/post-release-2.0.0` later if needed).
2. `git checkout main` (currently `ab51050`).
3. `git checkout -b release-3.0.0` → points at `ab51050`.

### B. Create + push release-3.0.0
4. `git push origin release-3.0.0` (remote: https://github.com/rivassh/sima.git).

### C. Merge into ../sima main
5. `cd /home/hamid/sima && git checkout main` (already there) && `git fetch origin release-3.0.0`.
6. `git merge --no-ff origin/release-3.0.0`. Record result: expected "Already up to date" (no-op). If commits differ, resolve conflicts and commit the merge.
7. Do NOT push `../sima main` yet — await user review.

### D. Local verify sima.adlr.ir
8. In `/home/hamid/sima-dev`: ensure `sima-dev` docker network exists.
9. `docker compose -f docker-compose.dev.yml --profile app up -d` (starts `sima-app` on 8016, `sima-nginx` on 8015).
10. `curl -sS -H 'Host: sima.adlr.ir' http://localhost:8015/` → expect a Laravel response (not nginx default 404).
11. Optionally set local `.env` `APP_URL=http://sima.adlr.ir` (gitignored, not committed) for full fidelity; confirm nginx `server_name sima.adlr.ir` routes the Host header.
12. Tear down: `docker compose -f docker-compose.dev.yml --profile app down`.

### E. Server deploy prep (document, do not execute unless user provides SIMA_HOST/SIMA_USER)
13. Copy `deploy/.env.example` → `deploy/.env`; fill `SIMA_HOST`, `SIMA_USER` (and `SIMA_SSH_KEY` if needed).
14. Ensure server `/opt/ymls/sima/.env` exists with `APP_URL=http://sima.adlr.ir`.
15. Ensure server `services/modular-mimo-adapter/api-keys.txt` exists.
16. Ensure server external network `SIMA_DOCKER_NETWORK` (default `sail`) exists.
17. Run: `deploy/deploy.sh` (runs Ansible `deploy/deploy.yml`, profile `sima-core`).

### F. Changelog
18. Edit `/home/hamid/sima-dev/CHANGELOG.md`: under `[Unreleased]`, add a `### Changed` entry:
   - Bold summary: **Release 3.0.0 branch merged into `../sima` main.**
   - Description: created `release-3.0.0` from `sima-dev` `main` (`ab51050`, "repair auth"), excluded current `bugfix/post-release-2.0.0` work; merged `--no-ff` into `../sima` `main` (no-op, same commit); prepared local + server verification path for `sima.adlr.ir` via `nginx/default.conf` `server_name sima.adlr.ir` and `deploy/deploy.sh`.
   - `Files: [docs/roadmaps/release-3.0.0.md](docs/roadmaps/release-3.0.0.md), [nginx/default.conf](nginx/default.conf:3), [deploy/deploy.sh](deploy/deploy.sh), [deploy/deploy.yml](deploy/deploy.yml)`.

## Risks & rollback
- Merge is expected no-op (`release-3.0.0` == `../sima main` == `ab51050`); no changes on main unless history diverged since fetch.
- Dirty submodule: stashed in step 1; do not commit it into `release-3.0.0`. Pop back onto `bugfix/post-release-2.0.0` to preserve the in-progress change.
- `.env` is gitignored: local `APP_URL=https://dev2.sima.adlr.ir` vs server `http://sima.adlr.ir` will not merge; each environment keeps its own.
- Rollback on `../sima main`: if merge produces unwanted changes, `git reset --keep main` / revert the merge commit before push.

## Validation
- `git -C /home/hamid/sima-dev branch --list release-3.0.0` exists and points at `ab51050`.
- `git -C /home/hamid/sima merge --no-ff origin/release-3.0.0` completes; `main` still at `ab51050` (expected no-op).
- `curl -sS -H 'Host: sima.adlr.ir' http://localhost:8015/` returns a Laravel response during local docker-compose run.
- `deploy/.env.example` present; checklist for SIMA_HOST/SIMA_USER and server-side `.env` + `api-keys.txt` documented in plan.
- `CHANGELOG.md` has `[Unreleased] ### Changed` entry for this merge.
