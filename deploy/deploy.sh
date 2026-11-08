#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd -- "${SCRIPT_DIR}/.." && pwd)"
CONFIG_FILE="${SCRIPT_DIR}/.env"

if [[ ! -f "${CONFIG_FILE}" ]]; then
    printf 'Missing %s; copy deploy/.env.example to deploy/.env and configure it.\n' "${CONFIG_FILE}" >&2
    exit 1
fi

set -a
# shellcheck source=/dev/null
source "${CONFIG_FILE}"
set +a

: "${SIMA_HOST:?Set SIMA_HOST in deploy/.env}"
: "${SIMA_USER:?Set SIMA_USER in deploy/.env}"

ansible_args=(
    -i "${SIMA_HOST},"
    --user "${SIMA_USER}"
    --port "${SIMA_SSH_PORT:-22}"
)

if [[ -n "${SIMA_SSH_KEY:-}" ]]; then
    ansible_args+=(--private-key "${SIMA_SSH_KEY}")
fi

ansible_args+=("$@")

exec ansible-playbook \
    "${ansible_args[@]}" \
    "${PROJECT_DIR}/deploy/deploy.yml"
