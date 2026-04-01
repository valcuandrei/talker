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

chmod -R ug+rwX storage bootstrap/cache

docker compose -f "${COMPOSE_FILE}" up -d --build --remove-orphans

docker compose -f "${COMPOSE_FILE}" exec -T laravel php artisan optimize:clear
docker compose -f "${COMPOSE_FILE}" exec -T laravel php artisan migrate --force
