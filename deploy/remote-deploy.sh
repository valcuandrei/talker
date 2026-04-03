#!/usr/bin/env bash

set -euo pipefail

APP_DIR="${1:-/home/andy/apps/talker}"
DEPLOY_BRANCH="${2:-main}"

log() {
    printf '\n[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$1"
}

cd "${APP_DIR}"

[ -f .env ] || { echo "Missing .env in ${APP_DIR}"; exit 1; }

log "Updating repository"
git fetch origin "${DEPLOY_BRANCH}"
git reset --hard "origin/${DEPLOY_BRANCH}"

log "Preparing writable directories"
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

log "Installing PHP dependencies"
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

log "Clearing Laravel caches"
php artisan optimize:clear

log "Running database migrations"
php artisan migrate --force

log "Caching Laravel configuration"
php artisan config:cache

log "Caching Laravel routes"
php artisan route:cache

log "Caching Blade views"
php artisan view:cache

log "Restarting queue workers"
php artisan queue:restart

if command -v systemctl >/dev/null 2>&1; then
    if sudo systemctl list-unit-files --type=service 2>/dev/null | grep -q '^talker-speaker\.service'; then
        log "Restarting talker-speaker service"
        sudo systemctl restart talker-speaker
    fi

    if sudo systemctl list-unit-files --type=service 2>/dev/null | grep -q '^php8\.4-fpm\.service'; then
        log "Reloading php8.4-fpm"
        sudo systemctl reload php8.4-fpm
    fi
fi

log "Deploy complete"
