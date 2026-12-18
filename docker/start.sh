#!/bin/sh
# Runs on every boot. A fresh container has no tables, and a free instance
# restarts often, so migrations and the config cache happen here, not in the
# image build.
set -e
cd /var/www/html

echo "== storage link"
php artisan storage:link 2>/dev/null || true

# Demo instances can run on a SQLite file inside the container (no external
# database, no egress). The file is created here because the container's
# filesystem starts empty; it does not survive a restart, which is why the
# demo seed below is allowed to run on every boot.
if [ "${DB_CONNECTION:-pgsql}" = "sqlite" ]; then
    DBFILE="${DB_DATABASE:-database/database.sqlite}"
    case "$DBFILE" in
        /*) ;;
        *) DBFILE="/var/www/html/$DBFILE" ;;
    esac
    echo "== sqlite file: $DBFILE"
    mkdir -p "$(dirname "$DBFILE")"
    [ -f "$DBFILE" ] || : > "$DBFILE"
    chmod 664 "$DBFILE"
fi

echo "== migrate"
php artisan migrate --force

# SEED_DEMO=true seeds the demo catalogue (labelled demo data) and Bilal's four
# delivery zones. Both seeders are idempotent, so a restart does not duplicate
# anything on a database that is kept between boots.
if [ "${SEED_DEMO:-false}" = "true" ]; then
    echo "== demo data"
    php artisan config:clear >/dev/null 2>&1 || true
    php artisan db:seed --class=DeliveryZonesSeeder --force || echo "!! zones seed failed"
    php artisan db:seed --class=DemoSeeder --force || echo "!! demo seed failed"
fi

echo "== config cache"
php artisan config:cache

echo "== serving on 0.0.0.0:${PORT:-8080}"
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
