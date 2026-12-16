#!/usr/bin/env bash
#
# deploy-pm4-models.sh — Publish ProcessMaker BPMN models to ProcessMaker V4
#
# Usage:
#   ./scripts/deploy-pm4-models.sh [process-id]
#
# Process IDs:
#   req1    — HR Form Submission (database/processes/req1_hr_form.bpmn)
#   req2    — Personnel Documents (database/processes/req2_personnel_documents.bpmn)
#   all     — Deploy both models
#
# Requires:
#   - PROCESSMAKER_BASE_URL and PROCESSMAKER_TOKEN in .env
#   - curl
#

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# Load .env if present
if [[ -f "$PROJECT_ROOT/.env" ]]; then
  # shellcheck disable=SC1090
  set -a
  source "$PROJECT_ROOT/.env"
  set +a
fi

BASE_URL="${PROCESSMAKER_BASE_URL:-http://10.1.14.95:83}"
TOKEN="${PROCESSMAKER_TOKEN:-}"

if [[ -z "$TOKEN" ]]; then
  echo "Error: PROCESSMAKER_TOKEN is not set. Aborting." >&2
  exit 1
fi

declare -A PROCESSES=(
  [req1]="database/processes/req1_hr_form.bpmn"
  [req2]="database/processes/req2_personnel_documents.bpmn"
)

deploy_process() {
  local process_id="$1"
  local bpmn_file="${PROCESSES[$process_id]:-}"

  if [[ -z "$bpmn_file" ]]; then
    echo "Error: Unknown process ID '$process_id'. Available: ${!PROCESSES[*]}" >&2
    return 1
  fi

  local bpmn_path="$PROJECT_ROOT/$bpmn_file"
  if [[ ! -f "$bpmn_path" ]]; then
    echo "Error: BPMN file not found: $bpmn_path" >&2
    return 1
  fi

  echo "Deploying ProcessMaker model: $process_id ($bpmn_file)"

  # ProcessMaker V4 process import endpoint (varies by version)
  # This is a placeholder — actual endpoint depends on PM4 installation
  local response
  response=$(curl -s -w "\n%{http_code}" \
    -X POST "$BASE_URL/api/1.0/processes" \
    -H "Authorization: Bearer $TOKEN" \
    -H "Accept: application/json" \
    -F "bpmn=@$bpmn_path" \
    -F "name=$process_id" \
    2>/dev/null) || true

  local http_code
  http_code=$(echo "$response" | tail -n1)
  local body
  body=$(echo "$response" | sed '$d')

  if [[ "$http_code" == "200" || "$http_code" == "201" ]]; then
    echo "  OK: $process_id deployed (HTTP $http_code)"
    echo "$body" | python3 -m json.tool 2>/dev/null || echo "$body"
  else
    echo "  FAIL: $process_id deployment failed (HTTP $http_code)" >&2
    echo "$body" >&2
    return 1
  fi
}

main() {
  local target="${1:-all}"

  echo "ProcessMaker Model Deployment"
  echo "  Base URL: $BASE_URL"
  echo "  Target: $target"
  echo ""

  if [[ "$target" == "all" ]]; then
    for pid in "${!PROCESSES[@]}"; do
      deploy_process "$pid" || true
    done
  else
    deploy_process "$target"
  fi

  echo ""
  echo "Deployment complete. Remember to:"
  echo "  1. Set PROCESSMAKER_REQ1_PROCESS_ID and PROCESSMAKER_REQ2_PROCESS_ID in .env"
  echo "  2. Set PROCESSMAKER_ENABLED=true when ready to use PM4 integration"
  echo "  3. Run: php artisan config:cache"
}

main "$@"
