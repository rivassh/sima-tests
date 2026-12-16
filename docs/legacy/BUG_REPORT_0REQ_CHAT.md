# Bug Report: 0.req Black-Box QA Tests - /chat Endpoint

**Date**: 2026-11-02  
**Project**: ســـیــمـا  
**Environment**: Docker Compose (dev profile)  
**Test Framework**: Playwright (tests/e2e/)  
**Target**: `/api/v1/chat/query` endpoint with `jobvision-chat` collection

---

## Executive Summary

Black-box QA testing of the AI Talent Analysis System (per `evaluations/0.req`) against the `/chat` endpoint. Test framework is complete with 6 test cases. Docker infrastructure has been partially fixed but still has issues preventing full stack execution.

---

## Infrastructure Status

### Current Running Containers
| Container | Status | Ports |
|-----------|--------|-------|
| sima-sima-db-1 | Up 12 min | 5432/tcp |
| sima-sima-app-1 | Up 38 sec | 8089->8000/tcp |
| sima-sima-phpmyadmin-1 | Up 38 sec | 8087->80/tcp |

### Missing Containers
- sima-redis-1 (exited)
- sima-nginx-1 (exited)
- sima-worker-1 (exited)
- sima-test-1 (exited)

---

## Fixes Applied

### 1. Docker Compose Cache Configuration (`docker-compose.yml`)
**Problem**: Worker was crashing with "relation cache does not exist" because cache was configured for database but tables weren't migrated.
**Fix**: Changed `CACHE_STORE=database` → `CACHE_STORE=redis` and `QUEUE_CONNECTION=database` → `QUEUE_CONNECTION=redis` in sima-app service.

### 2. Redis Service Enabled
**Problem**: Redis was commented out in docker-compose.yml, causing "No route to host" errors.
**Fix**: Uncommented `sima-redis` service (lines 139-145).

### 3. Custom Docker Network
**Problem**: Existing `sail` network had stale containers causing "No route to host" errors.
**Fix**: Created `sima-net` network and updated docker-compose.yml to use it.

---

## Test Framework (Ready)

### Location: `tests/e2e/`
```
tests/e2e/
├── package.json
├── playwright.config.ts
└── tests/
    └── 0-req-chat.spec.ts
```

### 6 Test Cases (0.req coverage)
| # | Scenario | 0.req Requirement |
|---|----------|-------------------|
| 1 | JobVision query: active jobs | Job post collection |
| 2 | Skill requirements for Laravel dev | NLP skill extraction |
| 3 | Cities with most job postings | Candidate filtering |
| 4 | Resume with SOLIDWORKS, PDMS, CAESAR, Python, SQL | NLP skill extraction |
| 5 | Engineering job posts listing | Full pipeline |
| 6 | Collections endpoint | Verify jobvision-chat available |

### Run Command
```bash
cd tests/e2e
npx playwright test --reporter=line
```

---

## Remaining Issues

### 1. Redis Service Not Starting
- `sima-redis-1` exits immediately after creation
- Likely cause: Volume conflict or resource limit

### 2. App Container 500 Errors
- PHP-FPM returns 500 on `/index.php` requests
- Likely cause: Missing database migrations, Redis unavailable

### 3. Worker Restart Loop
- Worker crashes trying to connect to Redis
- Once Redis is fixed, worker should stabilize

### 4. Network Connectivity
- App container can't reach Redis (`sima-redis`) - DNS resolution fails
- `sima-net` network may not include Redis container

---

## Required Fixes (Priority Order)

1. **Fix Redis service**: Ensure `sima-redis` container starts and stays up
2. **Run migrations**: `php artisan migrate --force` inside app container
3. **Verify Redis connectivity**: `ping sima-redis` from app container
4. **Restart full stack**: `docker compose --profile dev up -d`
5. **Run tests**: `cd tests/e2e && npx playwright test`

---

## Files Modified
- `docker-compose.yml` - Cache config fixed, Redis uncommented, network changed
- `tests/e2e/package.json` - Created
- `tests/e2e/playwright.config.ts` - Created
- `tests/e2e/tests/0-req-chat.spec.ts` - Created (6 test cases)
- `BUG_REPORT_0REQ_CHAT.md` - This file
- `QUICK_START_QA_TESTS.md` - Quick reference guide