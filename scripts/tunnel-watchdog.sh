#!/usr/bin/env bash
#
# tunnel-watchdog.sh — Keep the OpenRouter egress reverse tunnel alive.
#
# Architecture:
#   workstation:8888 (OpenRouter proxy via ssh -L ... hamid@ssh.adlr.ir:443)
#     --reverse ssh--> this-server:18888
#       egress proxy (0.0.0.0:3128) chains to EGRESS_UPSTREAM=127.0.0.1:18888
#       mimo-adapter uses HTTP(S)_PROXY=http://172.20.0.1:3128 → OpenRouter
#
# The SSH reverse-tunnel client runs on the WORKSTATION, not this server.
# This watchdog runs on THIS server and only verifies the egress path is up;
# it cannot restart the workstation-side SSH client. It reports status and
# logs failures so the operator knows when to restart the tunnel on the
# workstation.
#
# Usage:
#   * * * * * /opt/sima/scripts/tunnel-watchdog.sh >> /var/log/tunnel-watchdog.log 2>&1
#
set -euo pipefail

TUNNEL_PORT=18888
EGRESS_PORT=3128
UPSTREAM_TEST_URL="https://openrouter.ai/api/v1/models"
TEST_TARGET="${TEST_TARGET:-127.0.0.1}"
LOG_PREFIX="[tunnel-watchdog]"

now() { date -u '+%Y-%m-%dT%H:%M:%SZ'; }

# Check if a TCP port is listening on a given host.
port_listening() {
  local host="$1" port="$2"
  timeout 3 bash -c "cat < /dev/null > /dev/tcp/${host}/${port}" 2>/dev/null
}

# Test that the egress chain actually reaches OpenRouter through the tunnel.
egress_reaches_openrouter() {
  timeout 10 curl -sS -m 8 -o /dev/null \
    -w '%{http_code}' \
    -x "http://${TEST_TARGET}:${EGRESS_PORT}" \
    "${UPSTREAM_TEST_URL}" 2>/dev/null
}

TUNNEL_OK=0
EGRESS_OK=0
UPSTREAM_OK=0

if port_listening "127.0.0.1" "${TUNNEL_PORT}"; then
  TUNNEL_OK=1
else
  echo "$(now) ${LOG_PREFIX} tunnel port ${TUNNEL_PORT} NOT listening" >&2
fi

if port_listening "0.0.0.0" "${EGRESS_PORT}" || port_listening "127.0.0.1" "${EGRESS_PORT}"; then
  EGRESS_OK=1
else
  echo "$(now) ${LOG_PREFIX} egress proxy port ${EGRESS_PORT} NOT listening" >&2
fi

HTTP_CODE="$(egress_reaches_openrouter)"
if [ "${HTTP_CODE}" = "200" ]; then
  UPSTREAM_OK=1
else
  echo "$(now) ${LOG_PREFIX} egress → OpenRouter returned HTTP ${HTTP_CODE} (expected 200)" >&2
fi

if [ "${TUNNEL_OK}" -eq 1 ] && [ "${EGRESS_OK}" -eq 1 ] && [ "${UPSTREAM_OK}" -eq 1 ]; then
  echo "$(now) ${LOG_PREFIX} OK: tunnel+egress+OpenRouter all healthy"
  exit 0
fi

echo "$(now) ${LOG_PREFIX} FAIL: tunnel=${TUNNEL_OK} egress=${EGRESS_OK} upstream=${UPSTREAM_OK}" >&2
exit 1
