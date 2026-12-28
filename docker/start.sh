#!/usr/bin/env bash
#
# Runs the API, the queue worker and the scheduler in one container, for hosts
# that only offer a single process. The migrations run on every start.
set -euo pipefail

# A generated secret has no prefix, and Laravel needs it to decode the key.
if [ -n "${APP_KEY:-}" ] && [[ "$APP_KEY" != base64:* ]]; then
    export APP_KEY="base64:$APP_KEY"
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan db:seed --force

if [ "${APP_ENV:-production}" != production ] && [ -n "${DEMO_PASSWORD:-}" ]; then
    php artisan db:seed --class=DemoSeeder --force
fi

keep_running() {
    while true; do
        "$@" || true
        sleep 5
    done
}

keep_running php artisan queue:work --sleep=3 --tries=3 --max-time=3600 &
keep_running php artisan schedule:work &

export SERVER_NAME=":${PORT:-10000}"
exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile
