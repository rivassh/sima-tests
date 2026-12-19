#!/usr/bin/env bash
# scripts/stage-test.sh
# SIMA project-specific black-box stage tests
# Usage: stage-test.sh <base_url> <task-id>

set -euo pipefail

BASE_URL="${1:-}"
TASK_ID="${2:-}"

if [[ -z "$BASE_URL" ]]; then
  echo "Usage: $0 <base_url> <task-id>" >&2
  exit 1
fi

echo "=== SIMA Stage Tests ==="
echo "Base URL: $BASE_URL"
echo "Task ID:  $TASK_ID"

FAILED=0

# Test 1: Health endpoint
echo "Test 1: Health endpoint (/up)"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$BASE_URL/up" --max-time 10 || echo "000")
if [[ "$HTTP_CODE" == "200" ]]; then
  echo "  PASS: Health endpoint returns 200"
else
  echo "  FAIL: Health endpoint returned $HTTP_CODE (expected 200)"
  FAILED=1
fi

# Test 2: Chat endpoint (expecting 401 for unauthenticated)
echo "Test 2: Chat endpoint (/api/v1/chat/completions)"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" \
  -X POST "$BASE_URL/api/v1/chat/completions" \
  -H "Content-Type: application/json" \
  -d '{"messages":[{"role":"user","content":"Hello"}]}' \
  --max-time 15 || echo "000")
if [[ "$HTTP_CODE" == "401" ]]; then
  echo "  PASS: Chat endpoint returns 401 (unauthenticated as expected)"
else
  echo "  FAIL: Chat endpoint returned $HTTP_CODE (expected 401)"
  FAILED=1
fi

# Test 3: Admin routes (expecting 302 redirect to login)
echo "Test 3: Admin routes (expecting 302 redirect)"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$BASE_URL/admin" --max-time 10 || echo "000")
if [[ "$HTTP_CODE" == "302" ]]; then
  echo "  PASS: Admin route returns 302 (redirect to login)"
else
  echo "  FAIL: Admin route returned $HTTP_CODE (expected 302)"
  FAILED=1
fi

# Test 4: LLM health check (if script exists)
if [[ -f "scripts/llm_health_check.sh" ]]; then
  echo "Test 4: LLM health check script"
  if bash scripts/llm_health_check.sh; then
    echo "  PASS: LLM health check script executed successfully"
  else
    echo "  FAIL: LLM health check script failed"
    FAILED=1
  fi
else
  echo "Test 4: LLM health check script - SKIPPED (not found)"
fi

# Test 5: Run project unit/feature tests if available
if [[ -f "vendor/bin/pest" ]]; then
  echo "Test 5: Running Pest tests..."
  if php vendor/bin/pest --filter="llm_health_check" 2>/dev/null; then
    echo "  PASS: Pest tests for LLM health check passed"
  else
    echo "  FAIL: Pest tests for LLM health check failed"
    FAILED=1
  fi
elif [[ -f "vendor/bin/phpunit" ]]; then
  echo "Test 5: Running PHPUnit tests..."
  if php vendor/bin/phpunit --filter="llm" 2>/dev/null; then
    echo "  PASS: PHPUnit tests for LLM passed"
  else
    echo "  FAIL: PHPUnit tests for LLM failed"
    FAILED=1
  fi
else
  echo "Test 5: Unit tests - SKIPPED (no test runner found)"
fi

# Test 6: ProcessMaker health check
# Strict (gate-failing) for ProcessMaker tasks; warn-only for other tasks,
# so a stage without PM4 still passes non-PM work but PM work can no
# longer go DONE while no ProcessMaker is running (2026-12-16 incident).
echo "Test 6: ProcessMaker health check"
PM_STRICT=""
case "$TASK_ID" in
  *processmaker*|*ProcessMaker*|*PROCESSMAKER*|task-wbs-002|task-wbs-074|TASK-002|TASK-074) PM_STRICT="--strict" ;;
esac
if [[ -f "artisan" ]] && command -v php >/dev/null 2>&1; then
  if php artisan processmaker:health-check $PM_STRICT; then
    echo "  PASS: ProcessMaker health check"
  elif [[ -n "$PM_STRICT" ]]; then
    echo "  FAIL: ProcessMaker health check (strict)"
    FAILED=1
  else
    echo "  WARN: ProcessMaker health check failed (non-PM task, not gating)"
  fi
elif [[ -n "${PROCESSMAKER_BASE_URL:-}" ]]; then
  HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$PROCESSMAKER_BASE_URL/api/1.0/status" --max-time 10 || echo "000")
  case "$HTTP_CODE" in
    2*) echo "  PASS: ProcessMaker status endpoint returned $HTTP_CODE" ;;
    *)
      echo "  FAIL: ProcessMaker status endpoint returned $HTTP_CODE"
      [[ -n "$PM_STRICT" ]] && FAILED=1
      ;;
  esac
else
  echo "  SKIPPED: no artisan/php and PROCESSMAKER_BASE_URL unset"
  [[ -n "$PM_STRICT" ]] && FAILED=1
fi

echo "=== SIMA Stage Tests Complete ==="

if [[ $FAILED -eq 0 ]]; then
  echo "RESULT: ALL TESTS PASSED"
  exit 0
else
  echo "RESULT: SOME TESTS FAILED"
  exit 1
fi