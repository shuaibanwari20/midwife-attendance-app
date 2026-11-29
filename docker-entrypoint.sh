#!/bin/sh
set -e
# Back4App (and most container hosts) assign the port via $PORT.
PORT="${PORT:-8080}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# The public repo ships without secrets: generate the app key on first start.
ENV_FILE=/var/www/html/app-core/.env
if grep -q '^APP_KEY=$' "$ENV_FILE"; then
    php /var/www/html/app-core/artisan key:generate --force
fi
# If the host provides the public URL, record it for link generation.
if [ -n "${APP_URL:-}" ]; then
    sed -i "s|^APP_URL=.*|APP_URL=${APP_URL}|" "$ENV_FILE"
fi

# Feature 14 — permanent database: when the host provides a Postgres
# connection string (DATABASE_URL / DB_URL, e.g. Neon), point the app at it
# and build/refresh the schema on boot. Migrations + the admin seeder are
# idempotent, so restarts and redeploys never wipe data again.
if [ -n "${DATABASE_URL:-}" ] && [ -z "${DB_URL:-}" ]; then
    DB_URL="$DATABASE_URL"
fi
if [ -n "${DB_URL:-}" ]; then
    # BOTH the app and the migrations use the DIRECT Neon endpoint: the
    # pooled (PgBouncer transaction-mode) endpoint silently aborts
    # multi-statement transactions (SQLSTATE 25P02) — proven live
    # 2026-11-29: migrations crashed on it, and with the app on the pooled
    # URL every explicit DB::transaction flow (offline sync, force-delete)
    # returned HTTP 500 while single-statement writes worked. At this
    # app's scale (42 midwives + one admin) direct connections are fine.
    DIRECT_URL=$(printf '%s' "$DB_URL" | sed 's/-pooler\././')
    grep -v '^DB_CONNECTION=' "$ENV_FILE" > /tmp/env.new || true
    grep -v '^DB_URL=' /tmp/env.new > /tmp/env.tmp || true
    mv /tmp/env.tmp "$ENV_FILE"
    echo "DB_CONNECTION=pgsql" >> "$ENV_FILE"
    echo "DB_URL=${DIRECT_URL}" >> "$ENV_FILE"
    DB_URL="$DIRECT_URL" php /var/www/html/app-core/artisan migrate --force
    DB_URL="$DIRECT_URL" php /var/www/html/app-core/artisan db:seed --class=AdminSeeder --force
    chown -R www-data:www-data /var/www/html/app-core/storage /var/www/html/app-core/bootstrap/cache
fi
# Feature 1 — durable report photos on Cloudflare R2 (S3-compatible):
# pass the host's R2_* variables into the app env file so PHP can read
# them. Without them the app keeps photos on the local disk as before.
if [ -n "${R2_ACCOUNT_ID:-}" ]; then
    for k in R2_ACCOUNT_ID R2_BUCKET R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY R2_ENDPOINT R2_REGION; do
        eval "v=\${$k:-}"
        if [ -n "$v" ]; then
            grep -v "^${k}=" "$ENV_FILE" > /tmp/env.r2 || true
            mv /tmp/env.r2 "$ENV_FILE"
            echo "${k}=${v}" >> "$ENV_FILE"
        fi
    done
fi
exec "$@"
