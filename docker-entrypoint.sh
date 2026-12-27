#!/bin/bash
set -e

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q "^APP_KEY=base64" .env; then
    php artisan key:generate --force
fi

mkdir -p database storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
touch database/database.sqlite

php artisan migrate --force
php artisan db:seed --class=ResourceTemplateSeeder --force

# Create the initial admin account only if it does not exist yet.
php artisan make:filament-user \
    --name="Admin" \
    --email="admin@serverplus.local" \
    --password="password" \
    --no-interaction >/dev/null 2>&1 || true

exec supervisord -c /etc/supervisor/conf.d/serverplus.conf
