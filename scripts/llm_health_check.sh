#!/usr/bin/env bash
# scripts/llm_health_check.sh
# Task-wbs-001: LLM service startup health check
# Validates LLM gateway configuration and performs a real health check request
#
# Output format:
#   HEALTH_CHECK_SUCCESS|LLM_RESPONSE:<content>

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# Load environment configuration
if [[ -f "$PROJECT_ROOT/.env" ]]; then
  # shellcheck disable=SC1090
  source "$PROJECT_ROOT/.env"
fi

# Required configuration
LLM_API_KEY="${LLM_API_KEY:-}"
LLM_API_URL="${LLM_API_URL:-https://openrouter.ai/api/v1/chat/completions}"
LLM_MODEL="${LLM_MODEL:-openai/gpt-3.5-turbo}"
LLM_HEALTH_CHECK_ENABLED="${LLM_HEALTH_CHECK_ENABLED:-true}"

echo "=== LLM Health Check (task-wbs-001) ==="

# Validate configuration
if [[ -z "$LLM_API_KEY" ]]; then
  echo "ERROR: LLM_API_KEY not configured"
  exit 1
fi

if [[ "$LLM_HEALTH_CHECK_ENABLED" != "true" ]]; then
  echo "ERROR: LLM_HEALTH_CHECK_ENABLED is not true"
  exit 1
fi

echo "LLM API URL: $LLM_API_URL"
echo "LLM Model: $LLM_MODEL"
echo "LLM API Key: [configured]"

# Perform health check request
if command -v curl &>/dev/null; then
  RESPONSE=$(curl -s -w "\n%{http_code}" \
    -X POST "$LLM_API_URL" \
    -H "Authorization: Bearer $LLM_API_KEY" \
    -H "Content-Type: application/json" \
    -H "Accept: application/json" \
    -d '{"model":"'"$LLM_MODEL"'","messages":[{"role":"user","content":"Hello, respond with a short greeting"}]}' \
    --max-time 30 \
    --connect-timeout 10 \
    2>/dev/null || true)
  
  HTTP_CODE=$(echo "$RESPONSE" | tail -1)
  BODY=$(echo "$RESPONSE" | sed '$d')
  
  if [[ "$HTTP_CODE" == "200" ]]; then
    echo "HEALTH_CHECK_SUCCESS"
    echo "LLM_RESPONSE:$BODY"
    echo "LLM service health check: PASSED"
    exit 0
  else
    echo "ERROR: LLM health check returned HTTP $HTTP_CODE"
    echo "Response body: $BODY"
    exit 1
  fi
else
  echo "ERROR: curl not available for health check"
  exit 1
fi