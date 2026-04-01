#!/usr/bin/env bash

set -euo pipefail

APP_DIR="${1:-/home/andy/apps/talker}"
COMPOSE_FILE="${2:-compose.prod.yml}"
DEPLOY_BRANCH="${3:-main}"
APP_IMAGE="${4:-}"
PGSQL_IMAGE="${5:-}"
SPEAKER_IMAGE="${6:-}"
GHCR_USERNAME="${7:-}"
GHCR_TOKEN="${8:-}"

cd "${APP_DIR}"

[ -f "${COMPOSE_FILE}" ] || { echo "Missing compose file: ${COMPOSE_FILE}"; exit 1; }
[ -f .env ] || { echo "Missing .env in ${APP_DIR}"; exit 1; }

set -a
. ./.env
set +a

[ -n "${APP_IMAGE}" ] || { echo "Missing Laravel app image reference"; exit 1; }
[ -n "${PGSQL_IMAGE}" ] || { echo "Missing PostgreSQL image reference"; exit 1; }
[ -n "${SPEAKER_IMAGE}" ] || { echo "Missing speaker verification image reference"; exit 1; }

export LARAVEL_APP_IMAGE="${APP_IMAGE}"
export PGSQL_IMAGE="${PGSQL_IMAGE}"
export SPEAKER_IMAGE="${SPEAKER_IMAGE}"

git fetch origin "${DEPLOY_BRANCH}"
git reset --hard "origin/${DEPLOY_BRANCH}"

mkdir -p \
    bootstrap/cache \
    public/build \
    storage/app \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs

if ! chmod -R ug+rwX storage bootstrap/cache; then
  echo "Warning: chmod failed, continuing..."
fi

if [ -n "${GHCR_USERNAME}" ] && [ -n "${GHCR_TOKEN}" ]; then
    printf '%s' "${GHCR_TOKEN}" | docker login ghcr.io -u "${GHCR_USERNAME}" --password-stdin
fi

if docker compose -f "${COMPOSE_FILE}" config | grep build; then
    echo "ERROR: build detected in production compose" >&2
    exit 1
fi

docker compose -f "${COMPOSE_FILE}" pull
docker compose -f "${COMPOSE_FILE}" up -d --remove-orphans

for _ in $(seq 1 30); do
    if docker compose -f "${COMPOSE_FILE}" exec -T pgsql pg_isready -q -d "${DB_DATABASE}" -U "${DB_USERNAME}"; then
        break
    fi

    sleep 2
done

if ! docker compose -f "${COMPOSE_FILE}" exec -T pgsql pg_isready -q -d "${DB_DATABASE}" -U "${DB_USERNAME}"; then
    echo "PostgreSQL did not become ready in time" >&2
    exit 1
fi

docker compose -f "${COMPOSE_FILE}" exec -T laravel php artisan optimize:clear
docker compose -f "${COMPOSE_FILE}" exec -T laravel php artisan migrate --force
