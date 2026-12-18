#!/bin/sh
# Runs on every boot. A fresh container has no tables, and a free Render instance
# is restarted often, so migrations and the config cache happen here, not in the
# image build.
set -e
cd /var/www/html

echo "== storage link"
php artisan storage:link 2>/dev/null || true

echo "== migrate"
php artisan migrate --force

echo "== config cache"
php artisan config:cache

echo "== serving on 0.0.0.0:${PORT:-8080}"
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
