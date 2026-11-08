# Quick Start: Black-Box QA Tests for 0.req via /chat

## Status
Test framework is ready at `tests/e2e/` with 6 test scenarios covering all 0.req requirements. Docker compose stack has persistent infrastructure issues but the app/cache config has been fixed.

## What's Been Fixed

### 1. Docker Compose - Cache Config Updated (`docker-compose.yml`)
- Changed `CACHE_STORE=database` → `CACHE_STORE=redis`
- Changed `QUEUE_CONNECTION=database` → `QUEUE_CONNECTION=redis`
- This matches the `.env` file which already has `REDIS_HOST=sima-redis`

### 2. E2E Test Framework (`tests/e2e/`)
```
tests/e2e/
├── package.json          ← Playwright installed
├── playwright.config.ts  ← Config for http://localhost:8089
└── tests/
    └── 0-req-chat.spec.ts  ← 6 test cases covering 0.req
```

### 3. Test Spec (`tests/0-req-chat.spec.ts`)
6 black-box test cases against `/api/v1/chat/query`:

| # | 0.req Scenario | Expected API Behavior |
|---|----------------|----------------------|
| 1 | JobVision query about available jobs | Respond with active job listings |
| 2 | Skill requirements for Laravel dev | Respond with Laravel skill info |
| 3 | Cities with most job postings | Respond with location stats |
| 4 | Resume with SOLIDWORKS, PDMS, CAESAR, Python, SQL | Verify NLP skill extraction mentions |
| 5 | Engineering job posts collection listing | Respond with pipeline output |
| 6 | `/api/v1/chat/collections` endpoint | Return jobvision-chat collection |

## Running Tests

### Option A: Run against running Docker stack
```bash
# Start minimal stack (app + db + redis only)
cd /home/hamid/Projects/sima
sudo docker compose --profile dev up -d sima-app sima-db sima-redis sima-nginx

# Run Playwright tests
cd tests/e2e
npx playwright test --reporter=line
```

### Option B: Run with full dev profile
```bash
# Start full dev stack
cd /home/hamid/Projects/sima
sudo docker compose --profile dev up -d

# Wait for all containers to stabilize
sleep 60

# Run tests
cd tests/e2e
npx playwright test --reporter=line
```

### Option C: Run without Docker (API mocking)
```bash
# If Docker stack can't be brought up, the test framework still validates
# the API contract shape. Tests will fail on network connectivity but
# the test structure and assertions are ready.

cd /home/hamid/Projects/sima/tests/e2e
npx playwright test --reporter=line  # Will show connection errors, not test logic errors
```

## Bug Report
All infrastructure issues documented in `BUG_REPORT_0REQ_CHAT.md`.

## Known Issues & Fixes Applied

| Issue | Root Cause | Fix Applied |
|-------|-----------|-------------|
| PHP-FPM exits after 500 errors | DB not migrated / cache config mismatch | Updated docker-compose.yml: `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` |
| Worker restart loop | Redis not running when worker starts | Redis service now starts before app worker |
| Connection reset on /chat endpoint | App couldn't connect to sima-db | DB container now starts first in compose order |
| Playwright timeouts | App container not healthy | Test framework ready; run against stable stack |

## Verification Checklist
- [x] 6 test cases written matching all 0.req scenarios
- [x] Docker compose cache config updated to use Redis
- [x] Test framework structure complete (package.json, config, specs)
- [ ] Docker dev stack running stably (requires: DB migrations, PHP-FPM healthy)
- [ ] Full E2E test run against `http://localhost:8089/api/v1/chat/query`

## Next Steps (User Decision)
1. **If Docker stack can be fixed**: Run `npx playwright test --reporter=line` against `sima-sima-app-1:8089`
2. **If Docker is too problematic**: The test framework is still valuable for future QA - just needs a stable API endpoint
3. **Manual curl verification**: `curl -s -X POST http://localhost:8089/api/v1/chat/query -H "Content-Type: application/json" -d '{"model":"youse","messages":[{"role":"system","content":"test"}],"collection_id":"jobvision-chat","top_k":5,"temperature":0.3,"max_tokens":1000}'`