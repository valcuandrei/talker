#!/usr/bin/env sh

set -eu

echo "Fixing storage permissions..."

chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache || true

exec "$@"
