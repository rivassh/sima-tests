# Plan: Fix Chat Service Instability + Populate Multiagent Tasks

## Part 1 — Fix Chat Service Instability at `http://10.1.14.95`

### Goal
Fix three defects in the sima chat service at `http://10.1.14.95`:
1. Persian/non-Latin input → 502 Bad Gateway
2. Special characters → PHP `TypeError` 500 in `streamErrorResponse()`
3. Concurrent requests → hard block via `StreamGuardMiddleware` (no retry/queue)

### Source & workflow
- Source: `/opt/production/sima` on `10.1.14.95` (Laravel/PHP 8.4, nginx) — separate repo from `/home/hamid/tmux-supervisor`
- You create a git branch there, apply fixes, deploy, and test manually
- This agent cannot SSH or edit remote files

### Confirmed defects (from live testing)

| # | Input | Result | Severity | Source (error trace) |
|---|-------|--------|----------|----------------------|
| 1 | Persian query | `502 Bad Gateway` | Critical | nginx → PHP-FPM crash on UTF-8 stream |
| 2 | Special chars (`!!!@@@###$$$%%%^^^&&&`) | TypeError 500: `streamErrorResponse() Argument #1 ($data) must be of type array, stdClass given` | Critical | `app/Modules/Chat/Http/Controllers/ChatController.php` (~line 323, call site ~line 856 — verify on remote) |
| 3 | Parallel requests | "Too many concurrent streaming requests. Please wait and retry." | High | `app/Modules/Chat/Http/Middleware/StreamGuardMiddleware.php` (~line 93 — verify on remote) |
| 4 | Empty `messages` field | `422 Validation failed` | Medium | Laravel validation (works; friendlier message optional) |

### What works (no fix needed)
- `POST /api/v2/chat/completions` + auth → job listings
- `POST /api/v1/chat/completions` + auth → greeting
- `GET /api/v1/chat/stats` → candidates 69,201; jobs 141 (13 active); HR 4 employees, 7 departments
- Privacy: names/phones correctly refused; out-of-domain queries → graceful "not available"

### Tasks

**Phase 1 — Confirm state on `10.1.14.95`**
1. SSH into `10.1.14.95`; `cd /opt/production/sima`
2. `git status`, `git branch --show-current`, `git log --oneline -5`
3. Check service status: `systemctl status nginx` and PHP-FPM service
4. Check logs (nginx error log, PHP-FPM log, `storage/logs/laravel.log`) for `TypeError`, `streamErrorResponse`, `StreamGuardMiddleware`, 502
5. Confirm recovery: `GET /api/v1/health` and `POST /api/v2/chat/completions` (English query + valid Bearer token)

**Phase 2 — Fix critical bugs**
6. **Fix `streamErrorResponse` type mismatch** in `ChatController.php`: cast `$data` to `array` at method entry, or decode JSON with `assoc: true` at call site; ensure all error paths return array-shaped payload
7. **Fix Persian/non-Latin 502**: audit streaming response path in `ChatController.php` and `StreamGuardMiddleware.php`; verify `Content-Type: text/event-stream; charset=utf-8`; test with Persian input → expect 200
8. **Tune `StreamGuardMiddleware`**: replace hard `abort()` block with queued request, `Retry-After` header, or raised concurrency limit; add throttling log

**Phase 3 — Hardening**
9. **Early input validation**: reject/strip control characters and excessive special-character sequences before chat processing; return friendly 422, never 500
10. **Structured error logging**: include request ID in error responses and logs for streaming failures

**Phase 4 — Verification (you test manually)**
11. `git checkout -b fix/chat-instability-<date>`
12. Apply fixes, commit, deploy
13. Re-run probes:
    - Persian query → expect 200, not 502
    - Special characters → expect 200 or graceful 422, not TypeError 500
    - Rapid sequential requests → expect 200s or 429 with `Retry-After`, not hard blocks
    - Empty message → expect graceful 422
    - Normal English query → expect 200 (no regression)
14. Re-run blackbox chat tests: `BASE_URL=http://10.1.14.95 docker compose -f blackbox-tests/compose.yaml run --rm tester npx playwright test tests/chat.spec.ts tests/chat-topic-mismatch.spec.ts`

### Acceptance Criteria (Part 1 QA)

| # | Test | Expected result | Auth needed? |
|---|------|-----------------|--------------|
| AC1 | `POST /api/v2/chat/completions` with Persian query | HTTP 200, valid chat response, no 502 | Yes (Bearer) |
| AC2 | `POST /api/v2/chat/completions` with special chars | HTTP 200 or graceful 422, never TypeError 500 | Yes (Bearer) |
| AC3 | Rapid sequential requests (5+ quick succession) | HTTP 200s or 429 with `Retry-After`, never hard block | Yes (Bearer) |
| AC4 | `POST /api/v2/chat/completions` with empty `messages` | HTTP 422 with friendly message | Yes (Bearer) |
| AC5 | `POST /api/v2/chat/completions` normal English query | HTTP 200, valid response (no regression) | Yes (Bearer) |
| AC6 | `GET /api/v1/health` | HTTP 200, `{"status":"healthy"}` | No |
| AC7 | `GET /api/v1/chat/stats` | HTTP 200, candidates/jobs/HR data present | Yes (Bearer) |
| AC8 | Blackbox chat tests against `BASE_URL=http://10.1.14.95` | All tests green | Yes (Bearer, via tests) |
| AC9 | `POST /api/v2/chat/completions` without auth token | HTTP 401/403 (auth enforced) | No |

**Note:** QA stated no auth needed. AC6 and AC9 are fully QA-verifiable without auth. AC1–AC5, AC7, AC8 require a Bearer token to reproduce critical bugs; these are verified by the implementer in Phase 4 step 13. To obtain a token: `POST /api/mobile-auth/send-otp` with phone `+989120000000`, then `POST /api/mobile-auth/verify-otp` with code `123456`, extract `token`, use as `Authorization: Bearer <token>`.

### Rollback
- Regression: `git checkout <previous-branch>` and redeploy; keep pre-fix branch until verification passes

---

## Part 2 — Populate Multiagent Tasks (`~/multiagent/state/tasks.json`)

### Goal
Fill the multiagent task state: populate missing QA/review/stage evidence, assign QA engineers/reviewers, and advance tasks through the lifecycle per AGENTS.md.

### Source & constraints
- Working directory: `~/multiagent`
- Source code at `/opt/production/sima` (template) — separate from chat service fix
- `YOUR_ID = ses_772c7c77b6c39485025773c07eb336d0` (from `YOUR_ID` file — do not fabricate)
- Lease TTL = 120s (actual scripts hardcode this; AGENTS.md says 300 but scripts enforce 120)
- Scope mapping for lease scripts: `sima`→`state/sima/`, `hr`→`state/candash/`, `omr`→`state/shared/`, `pm`→`state/processmaker/`, default→`state/leases.json`
- Coordination branch: `master`
- All tasks here are `TASK-*` → SIMA project key → `state/sima/tasks.json`

### Current task inventory (from `state/tasks.json`)

| Status | Count | Task IDs |
|--------|-------|----------|
| NEEDS_QA | ~26 | TASK-024, TASK-001–015, TASK-025–032, TASK-091, TASK-092 |
| NEEDS_REVIEW | ~29 | TASK-093, TASK-095, TASK-096–107, TASK-REFACTOR-001–015 |
| REVISE | 2 | TASK-094, TASK-049 |
| TODO | 4 | TASK-086, TASK-088, TASK-089, TASK-090 |
| IN_PROGRESS | 1 | TASK-087 |

All NEEDS_QA tasks share `stage_evidence`: "Board remediation 2026-12-19: DONE without QA evidence object/QA recommendation; re-enter QA→Review→Stage." — they lack proper QA evidence and need to re-enter the lifecycle.

### Lifecycle (per AGENTS.md)

```
TODO → IN_PROGRESS → NEEDS_QA → QA_PASSED | QA_FAILED → NEEDS_REVIEW → IN_REVIEW → DONE
                                                      ↳ REVISE → IN_PROGRESS
```

Valid transitions (from `scripts/validate_transitions.js`):
`TODO→IN_PROGRESS`, `IN_PROGRESS→NEEDS_QA`, `IN_PROGRESS→REVISE`, `NEEDS_QA→QA_PASSED`, `NEEDS_QA→QA_FAILED`, `QA_PASSED→NEEDS_REVIEW`, `QA_FAILED→REVISE`, `NEEDS_REVIEW→IN_REVIEW`, `IN_REVIEW→DONE`, `IN_REVIEW→REVISE`, `REVISE→IN_PROGRESS`, `DONE→STAGE_VERIFIED`

Role separation: Author ≠ QA ≠ Reviewer. Terminal states (DONE, STAGE_VERIFIED) require 3 distinct identities.

### Two-phase locking (per AGENTS.md)

All `state/tasks.json` mutations require:
1. Acquire lease: `scripts/acquire_lease_partitioned.sh sima` (TTL 120s, renew if work exceeds TTL)
2. `git fetch origin && git pull --rebase origin master`
3. Mutate `state/sima/tasks.json` + `state/team_log.md` (append-only — never rewrite/truncate)
4. Commit: `git add state/sima/tasks.json state/team_log.md && git commit -m "..." && git push origin master`
5. Release lease: `scripts/release_lease_partitioned.sh sima`

### Tasks (ordered)

**Phase 1 — Preflight and inventory**
1. `cd ~/multiagent`
2. `git status --porcelain` — inspect all changed/untracked paths; do not discard work
3. `git fetch origin && git pull --rebase origin master`
4. Read current `state/sima/tasks.json` — confirm task inventory matches table above
5. Read `state/sima/team_log.md` — append-only ledger; never rewrite or truncate
6. Confirm `YOUR_ID=ses_772c7c77b6c39485025773c07eb336d0` is exported

**Phase 2 — QA pass on NEEDS_QA tasks (sequentially)**

For each task in NEEDS_QA status:
7. Acquire lease: `scripts/acquire_lease_partitioned.sh sima`
8. Claim QA: set `qa_engineer = YOUR_ID`; commit and push
9. Release lease
10. Run QA verification (no lease held):
    - Run local test suite matching `docs/SPEC.md` acceptance criteria
    - Perform exploratory testing against acceptance criteria
    - Verify code quality: linting, formatting, security
    - Capture exact terminal outputs
11. Re-acquire lease
12. Update task:
    - QA PASSED: status = `QA_PASSED`, add `qa_evidence` object per `verify_qa_evidence.js` schema
    - QA FAILED: status = `QA_FAILED`, add `qa_evidence` object, set `last_error`
    - Append QA result to `state/sima/team_log.md`
13. Commit: `git add state/sima/tasks.json state/sima/team_log.md && git commit -m "qa(${task.id}): [PASSED|FAILED]" && git push origin master`
14. Release lease
15. Repeat for all NEEDS_QA tasks

**Phase 3 — Review pass on NEEDS_REVIEW tasks**

For each task in NEEDS_REVIEW status:
16. Acquire lease
17. Claim review: set `reviewer = YOUR_ID`, status = `IN_REVIEW`; commit and push
18. Release lease
19. Review (no lease held):
    - Run local test suite
    - Review for anti-patterns, regressions, security flaws
    - Verify role separation: Reviewer ≠ Author ≠ QA
    - Capture diagnostic logs
20. Re-acquire lease
21. Update task:
    - PASS: status = `DONE`, add `review_evidence` object per `verify_review_evidence.js` schema
    - FAIL: status = `REVISE`, add `review_evidence`, set `last_error`
    - Append review result to `state/sima/team_log.md`
22. Commit and push
23. Release lease
24. Repeat for all NEEDS_REVIEW tasks

**Phase 3.5 — Stage verification on DONE tasks**
25. For each DONE task:
    - Resolve project key: `scripts/get-project-key.sh <task-id>` → `SIMA`
    - **Note:** `SIMA_STAGE_PATH` is not set in `.env` (commented out as `#SIMA_STAGE_PATH=/opt/sima`) — stage deployment may not be configurable yet
    - If stage path is available: acquire stage lock, deploy via `scripts/deploy-to-stage.sh <task-id>`, run tests via `scripts/run-stage-tests.sh <task-id>`
    - If PASS: merge task branch to base branch, release stage lock, update `stage_verified_at` and `stage_evidence`
    - If FAIL: release stage lock, status = `REVISE`, set `last_error`
    - Commit and push state changes

**Phase 4 — REVISE tasks (TASK-094, TASK-049)**
26. Re-scope against current codebase (per `last_error` notes)
27. Move through IN_PROGRESS → NEEDS_QA → QA_PASSED → NEEDS_REVIEW → IN_REVIEW → DONE (following Phases 2-3)

**Phase 5 — Validation**
28. `node scripts/validate_transitions.js` — all transitions valid, exit 0
29. `node scripts/verify_qa_evidence.js` — QA evidence valid, exit 0
30. `node scripts/verify_review_evidence.js` — review evidence valid, exit 0
31. `node scripts/verify_role_separation.js` — Author ≠ QA ≠ Reviewer, exit 0
32. All tasks in DONE or STAGE_VERIFIED state (or REVISE with clear `last_error`)

### Acceptance Criteria (Part 2 QA)

| # | Test | Expected result |
|---|------|-----------------|
| MAC1 | All previously-NEEDS_QA tasks now have `qa_evidence` object with all required fields | ✅ |
| MAC2 | All QA_PASSED tasks have status `QA_PASSED` and `qa_engineer` set to a `ses_*` ID | ✅ |
| MAC3 | All QA_FAILED tasks have status `QA_FAILED` and non-zero `qa_evidence.exitCode` | ✅ |
| MAC4 | All NEEDS_REVIEW/IN_REVIEW tasks have `review_evidence` object | ✅ |
| MAC5 | All IN_REVIEW/DONE tasks have `reviewer` set and `review_evidence.reviewer` matches | ✅ |
| MAC6 | All DONE tasks have `stage_verified_at` and `stage_evidence` (if stage path configured) | ✅ |
| MAC7 | `validate_transitions.js` exits 0 | ✅ |
| MAC8 | `verify_qa_evidence.js` exits 0 | ✅ |
| MAC9 | `verify_review_evidence.js` exits 0 | ✅ |
| MAC10 | `verify_role_separation.js` exits 0 | ✅ |

### Constraints (Part 2)
- Plan Mode: no source edits or mutating commands by this agent
- Requires git push access to `~/multiagent` origin/master
- Role separation enforced: cannot QA and review the same task
- Lease TTL: 120s (scripts enforce this; AGENTS.md says 300 but is not what scripts use)
- `state/sima/team_log.md` is append-only — never rewrite or truncate
- `SIMA_STAGE_PATH` not configured in `.env` — stage verification (Phase 3.5) may be blocked until configured

---

## Cross-cutting notes

- **Two different hosts:** Chat service is at `10.1.14.95` (`BASE_URL` in `.env`). SIMA stage SSH target is `aiadmin@10.1.170.43` (`SIMA_STAGE_SSH` in `.env`) — these are distinct; do not conflate them.
- **Plan Mode:** This agent cannot SSH, edit remote files, or run mutating git commands. Both parts require an implementation-capable agent with access to `10.1.14.95` (Part 1) and `~/multiagent` git push access (Part 2).
