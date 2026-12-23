#!/bin/sh
set -eu

PORT="${PORT:-8080}"
PIKIT_RUN_WORKER="${PIKIT_RUN_WORKER:-true}"
PIKIT_RUN_SCHEDULER="${PIKIT_RUN_SCHEDULER:-true}"

rm -f public/hot

# Clear any stale cached bootstrap files and refresh discovery
rm -f bootstrap/cache/*.php
php artisan package:discover --ansi
php artisan config:clear

# Wait for MySQL and apply pending migrations
until php artisan migrate --force; do
    echo "Waiting for MySQL..."
    sleep 5
done

php artisan storage:link --force || true

# Configure Apache to listen on Railway/host PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

for module in mpm_event mpm_worker; do
    if [ -e "/etc/apache2/mods-enabled/${module}.load" ]; then
        a2dismod "$module"
    fi
done
a2enmod mpm_prefork
apache2ctl configtest

WORKER_PID=""
SCHEDULER_PID=""

cleanup() {
    if [ -n "$WORKER_PID" ]; then
        kill "$WORKER_PID" 2>/dev/null || true
    fi
    if [ -n "$SCHEDULER_PID" ]; then
        kill "$SCHEDULER_PID" 2>/dev/null || true
    fi
}

trap cleanup INT TERM

if [ "$PIKIT_RUN_WORKER" = "true" ]; then
    (
        while true; do
            php artisan queue:work --sleep=3 --tries=3 --max-time=3600 || true
            sleep 2
        done
    ) &
    WORKER_PID=$!
fi

if [ "$PIKIT_RUN_SCHEDULER" = "true" ]; then
    php artisan schedule:work &
    SCHEDULER_PID=$!
fi

exec apache2-foreground
