#!/usr/bin/env bash
# find-open-questions.sh
# Scans the codebase for unresolved open questions (TBD, TODO, FIXME, unknown, ???)
# in the JobVision token renewal files and reports them.
#
# Usage: ./scripts/find-open-questions.sh

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SUBMODULE_DIR="$REPO_ROOT/blackbox-tests/sima-blackbox-tests"
PLAN_FILE="$REPO_ROOT/.kilo/plans/1797759568962-jobvision-playwright-token-scheduler.md"

echo "=== Open Questions Report: JobVision Token Renewal ==="
echo ""

# --- Scan plan file for "Open questions" section ---
echo "--- Open questions from plan file ---"
if [ -f "$PLAN_FILE" ]; then
  in_questions=false
  while IFS= read -r line; do
    if echo "$line" | grep -q '^## Open questions'; then
      in_questions=true
      continue
    fi
    if [ "$in_questions" = true ]; then
      if echo "$line" | grep -qE '^## '; then
        break
      fi
      echo "  $line"
    fi
  done < "$PLAN_FILE"
else
  echo "  Plan file not found: $PLAN_FILE"
fi
echo ""

# --- Scan for markers in spec file ---
echo "--- Markers in jobvision-token.spec.ts ---"
SPEC_FILE="$SUBMODULE_DIR/tests/jobvision-token.spec.ts"
if [ -f "$SPEC_FILE" ]; then
  grep -nE '(TBD|TODO|FIXME|unknown|\?\?\?)' "$SPEC_FILE" 2>/dev/null || echo "  (none found)"
else
  echo "  Spec file not found: $SPEC_FILE"
fi
echo ""

# --- Scan for markers in discover-login.js ---
echo "--- Markers in discover-login.js ---"
DISCOVER_FILE="$SUBMODULE_DIR/scripts/discover-login.js"
if [ -f "$DISCOVER_FILE" ]; then
  grep -nE '(TBD|TODO|FIXME|unknown|\?\?\?)' "$DISCOVER_FILE" 2>/dev/null || echo "  (none found)"
else
  echo "  Discover script not found: $DISCOVER_FILE"
fi
echo ""

# --- Scan for selectors/storage key placeholders ---
echo "--- Placeholder values in submodule .env files ---"
for envfile in "$SUBMODULE_DIR/.env" "$SUBMODULE_DIR/.env.example"; do
  if [ -f "$envfile" ]; then
    echo "  File: $envfile"
    grep -nE '(your-employer-email|your-employer-password|= *$)' "$envfile" 2>/dev/null || echo "    (no placeholder values found)"
  fi
done
echo ""

# --- Check VNC service presence ---
echo "--- Debug/VNC services ---"
if grep -q 'sima-vnc' "$REPO_ROOT/docker-compose.yml" 2>/dev/null; then
  echo "  sima-vnc: present in docker-compose.yml (profile: debug)"
else
  echo "  sima-vnc: NOT found in docker-compose.yml"
fi
if grep -q 'vnc:' "$SUBMODULE_DIR/compose.yaml" 2>/dev/null; then
  echo "  vnc: present in blackbox-tests compose.yaml (profile: debug)"
else
  echo "  vnc: NOT found in blackbox-tests compose.yaml"
fi
echo ""

echo "=== End of report ==="
