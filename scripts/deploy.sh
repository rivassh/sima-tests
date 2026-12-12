#!/usr/bin/env bash
#
# Deploy the current checkout to the live SIMA clone over SSH.
#
# The live server has no GitHub credentials, so this ships the delta as an
# incremental git bundle, fast-forwards the live branch, then verifies the
# application. Any health-check failure rolls the live clone back.
#
# Usage:
#   ./scripts/deploy.sh
#   DEPLOY_HOST=aiadmin@host DEPLOY_PATH=/opt/sima ./scripts/deploy.sh

set -euo pipefail

REPO_ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)

DEPLOY_HOST=${DEPLOY_HOST:-aiadmin@10.1.170.43}
DEPLOY_PATH=${DEPLOY_PATH:-/opt/sima}
DEPLOY_BRANCH=${DEPLOY_BRANCH:-develop}
DEPLOY_CONTAINER=${DEPLOY_CONTAINER:-sima-sima-app-1}
APP_PORT=${APP_PORT:-8089}
APP_HOST_HEADER=${APP_HOST_HEADER:-10.1.14.95}
HEALTH_PATHS=${HEALTH_PATHS:-"/ /chat /hr/dashboard"}
APP_LOG=${APP_LOG:-/var/www/websites/sima/storage/logs/laravel.log}
FATAL_PATTERN='FatalError|must be compatible|Unknown named parameter|Internal Server Error'
SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=10 -o ServerAliveInterval=15)

log() { printf '[deploy] %s\n' "$*"; }
die() { printf '[deploy] ERROR: %s\n' "$*" >&2; exit 1; }

ssh_run() { ssh "${SSH_OPTS[@]}" "$DEPLOY_HOST" "$@"; }

cd "$REPO_ROOT"
[ -d .git ] || die "not a git repository: $REPO_ROOT"

LOCAL_HEAD=$(git rev-parse HEAD)
LOCAL_BRANCH=$(git rev-parse --abbrev-ref HEAD)
log "local  ${LOCAL_BRANCH} @ ${LOCAL_HEAD}"
if [ -n "$(git status --porcelain)" ]; then
    log "warning: working tree has uncommitted changes; only committed HEAD is deployed"
fi

# --- preflight on the live clone ------------------------------------------------
REMOTE_STATE=$(ssh_run "cd '$DEPLOY_PATH' && git rev-parse --abbrev-ref HEAD && git rev-parse HEAD && git status --porcelain")
mapfile -t REMOTE_LINES <<< "$REMOTE_STATE"
REMOTE_BRANCH=${REMOTE_LINES[0]:-}
PREV_HEAD=${REMOTE_LINES[1]:-}
[ -n "$REMOTE_BRANCH" ] && [ -n "$PREV_HEAD" ] || die "could not read live clone state"

[ "$REMOTE_BRANCH" = "$DEPLOY_BRANCH" ] || die "live clone is on '$REMOTE_BRANCH', expected '$DEPLOY_BRANCH'"

for line in "${REMOTE_LINES[@]:2}"; do
    [ -z "$line" ] && continue
    case "$line" in
        " M processmaker"|"?? "*) ;;
        *) die "unexpected local change on live clone: $line" ;;
    esac
done
log "remote ${REMOTE_BRANCH} @ ${PREV_HEAD}"

LOG_LINES=$(ssh_run "docker exec '$DEPLOY_CONTAINER' sh -lc 'wc -l < $APP_LOG 2>/dev/null || echo 0'" | tr -dc '0-9')
LOG_LINES=${LOG_LINES:-0}

health_check() {
    local output path code markers failed=0
    output=$(ssh_run "for p in $HEALTH_PATHS; do code=\$(curl -s --max-time 10 -o /tmp/deploy-health.html -w '%{http_code}' -H 'Host: $APP_HOST_HEADER' 'http://127.0.0.1:$APP_PORT'\$p); markers=\$(grep -cE '$FATAL_PATTERN' /tmp/deploy-health.html 2>/dev/null || true); echo \"\$p \$code \$markers\"; done")

    while IFS= read -r line; do
        [ -z "$line" ] && continue
        read -r path code markers <<< "$line"
        if [[ ! "$code" =~ ^[23][0-9][0-9]$ ]] || [ "${markers:-0}" -ne 0 ]; then
            log "health FAIL ${path} -> ${code} (fatal markers: ${markers:-0})"
            failed=1
        else
            log "health ok   ${path} -> ${code}"
        fi
    done <<< "$output"

    return "$failed"
}

rollback() {
    log "rolling live clone back to ${PREV_HEAD}"
    if ssh_run "cd '$DEPLOY_PATH' && git reset --keep '$PREV_HEAD'"; then
        log "rollback complete"
    else
        log "rollback FAILED; manual intervention required"
    fi
}

if [ "$PREV_HEAD" = "$LOCAL_HEAD" ]; then
    log "live clone already at ${LOCAL_HEAD}; nothing to deploy"
else
    git cat-file -e "${PREV_HEAD}^{commit}" 2>/dev/null \
        || die "live HEAD ${PREV_HEAD} is not present locally; fetch it before deploying"
    git merge-base --is-ancestor "$PREV_HEAD" "$LOCAL_HEAD" \
        || die "live HEAD is not an ancestor of ${LOCAL_HEAD}; refusing non-fast-forward deploy"

    TMP_REF="refs/deploy/$(date +%s)-$$"
    BUNDLE=$(mktemp /tmp/sima-deploy-XXXXXX.bundle)
    REMOTE_BUNDLE="/tmp/sima-deploy-$$.bundle"
    trap 'rm -f "$BUNDLE"; ssh_run "rm -f $REMOTE_BUNDLE" >/dev/null 2>&1 || true' EXIT

    git update-ref "$TMP_REF" "$LOCAL_HEAD"
    git bundle create "$BUNDLE" "${PREV_HEAD}..${TMP_REF}" >/dev/null
    git update-ref -d "$TMP_REF"

    log "shipping $(du -h "$BUNDLE" | cut -f1) delta ${PREV_HEAD:0:7}..${LOCAL_HEAD:0:7}"
    scp "${SSH_OPTS[@]}" "$BUNDLE" "${DEPLOY_HOST}:${REMOTE_BUNDLE}" >/dev/null

    ssh_run "cd '$DEPLOY_PATH' && git fetch '$REMOTE_BUNDLE' '$TMP_REF:refs/remotes/deploy/latest' && git merge --ff-only refs/remotes/deploy/latest" >/dev/null
    ssh_run "cd '$DEPLOY_PATH' && test \"\$(git rev-parse HEAD)\" = '$LOCAL_HEAD'" \
        || { rollback; die "live clone did not reach ${LOCAL_HEAD}"; }

    log "live clone now at ${LOCAL_HEAD}"
fi

log "clearing Laravel caches"
ssh_run "docker exec -w /var/www/websites/sima '$DEPLOY_CONTAINER' php artisan optimize:clear" >/dev/null 2>&1 \
    || log "warning: optimize:clear failed (non-fatal)"

if ! health_check; then
    if [ "$PREV_HEAD" != "$LOCAL_HEAD" ]; then
        rollback
    fi
    die "health checks failed"
fi

NEW_ERRORS=$(ssh_run "docker exec '$DEPLOY_CONTAINER' sh -lc 'tail -n +$((LOG_LINES + 1)) $APP_LOG 2>/dev/null | grep -c ERROR || true'" | tr -dc '0-9')
NEW_ERRORS=${NEW_ERRORS:-0}
if [ "$NEW_ERRORS" -gt 0 ]; then
    log "warning: ${NEW_ERRORS} new ERROR line(s) in the app log since deploy"
else
    log "no new ERROR lines in the app log"
fi

PENDING_MIGRATIONS=$(ssh_run "docker exec -w /var/www/websites/sima '$DEPLOY_CONTAINER' php artisan migrate:status 2>/dev/null | grep -c Pending || true" | tr -dc '0-9')
PENDING_MIGRATIONS=${PENDING_MIGRATIONS:-0}
if [ "$PENDING_MIGRATIONS" -gt 0 ]; then
    log "warning: ${PENDING_MIGRATIONS} pending migration(s); review and run 'php artisan migrate --force' when approved"
else
    log "no pending migrations"
fi

log "deploy OK: ${LOCAL_BRANCH} @ ${LOCAL_HEAD} is live"
