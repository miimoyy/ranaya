#!/bin/sh
set -e

cd /var/www/html

PORT="${PORT:-80}"

sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ -z "${APP_KEY:-}" ]; then
    APP_KEY="$(php artisan key:generate --show)"
    export APP_KEY
    echo "APP_KEY belum diset; kunci sementara dibuat untuk container ini."
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan storage:link >/dev/null 2>&1 || true

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

if [ "${SEED_DEMO:-false}" = "true" ]; then
    USER_COUNT="$(php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tr -dc '0-9')"

    if [ "${USER_COUNT:-0}" = "0" ]; then
        php artisan db:seed --force
    fi
fi

chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
