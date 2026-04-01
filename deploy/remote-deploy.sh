#!/usr/bin/env bash

set -euo pipefail

APP_DIR="${1:-/home/andy/apps/talker}"
COMPOSE_FILE="${2:-compose.prod.yml}"
DEPLOY_BRANCH="${3:-main}"

[ -f "${COMPOSE_FILE}" ] || { echo "Missing compose file: ${COMPOSE_FILE}"; exit 1; }
cd "${APP_DIR}"

[ -f .env ] || { echo "Missing .env in ${APP_DIR}"; exit 1; }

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

docker compose -f "${COMPOSE_FILE}" up -d --build --remove-orphans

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
