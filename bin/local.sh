#!/bin/bash
# Run Clarity Media Place on this computer for trying it out before hosting.
# MySQL runs in Docker; the site runs on PHP's built-in server. Data is kept between runs.
#
#   bin/local.sh start    start MySQL and the site at http://127.0.0.1:8080 (Ctrl+C stops the site)
#   bin/local.sh stop     stop MySQL (data is kept)
#   bin/local.sh reset    wipe the local database and files and reload the demo data
#   bin/local.sh backup   run bin/backup.php against the local data (into .local/backups)
#
# The first start creates .local/ (not committed): passwords, the app key, uploaded files and
# local settings in .local/env. Add SMTP settings there to try real email.
# Needs: Docker, and PHP 8.2+ with pdo_mysql, fileinfo and openssl.

set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd)
LOCAL=$ROOT/.local
CONTAINER=clarity-local-mysql
VOLUME=clarity-local-mysql-data
DB_PORT=${LOCAL_DB_PORT:-3307}
APP_PORT=${LOCAL_APP_PORT:-8080}

first_time_setup() {
    mkdir -p "$LOCAL/storage"
    chmod 700 "$LOCAL"
    if [ ! -f "$LOCAL/env" ]; then
        umask 077
        cat > "$LOCAL/env" <<EOF
# Local settings for bin/local.sh. Not committed. Delete this folder to start completely fresh.
DB_HOST=127.0.0.1
DB_PORT=$DB_PORT
DB_NAME=clarity_media_place
DB_USER=clarity
DB_PASS=$(php -r 'echo bin2hex(random_bytes(16));')
DB_ROOT_PASS=$(php -r 'echo bin2hex(random_bytes(16));')
APP_KEY=$(php -r 'echo bin2hex(random_bytes(32));')
APP_ENV=local
APP_URL=http://127.0.0.1:$APP_PORT
APP_TIMEZONE=Africa/Nairobi
STORAGE_PATH=$LOCAL/storage
# To try real email, fill these in (see README, Email), then restart:
SMTP_HOST=
SMTP_PORT=587
SMTP_USER=
SMTP_PASS=
SMTP_FROM=
STUDIO_NOTIFY_EMAIL=
EOF
        echo "Created .local/env with new random passwords and app key."
    fi
}

load_env() {
    set -a
    # shellcheck disable=SC1091
    . "$LOCAL/env"
    set +a
}

mysql_app() { docker exec -i "$CONTAINER" mysql -u"$DB_USER" -p"$DB_PASS" --default-character-set=utf8mb4 "$@" 2>&1 | grep -v 'Using a password' || true; }

start_mysql() {
    if ! docker container inspect "$CONTAINER" >/dev/null 2>&1; then
        echo "Creating the local MySQL 8.0 container (first time only)..."
        docker run -d --name "$CONTAINER" -v "$VOLUME:/var/lib/mysql" -p "127.0.0.1:$DB_PORT:3306" \
            -e MYSQL_ROOT_PASSWORD="$DB_ROOT_PASS" -e MYSQL_DATABASE="$DB_NAME" \
            -e MYSQL_USER="$DB_USER" -e MYSQL_PASSWORD="$DB_PASS" mysql:8.0 >/dev/null
    elif [ "$(docker container inspect -f '{{.State.Running}}' "$CONTAINER")" != "true" ]; then
        docker start "$CONTAINER" >/dev/null
    fi
    printf 'Waiting for MySQL'
    for _ in $(seq 1 90); do
        if docker exec "$CONTAINER" mysql -u"$DB_USER" -p"$DB_PASS" -e 'SELECT 1' "$DB_NAME" >/dev/null 2>&1; then
            echo " ready."
            return
        fi
        printf '.'; sleep 2
    done
    echo; echo "MySQL did not become ready. See: docker logs $CONTAINER" >&2
    exit 1
}

load_demo_data() {
    echo "Loading the database layout and demo data..."
    mysql_app "$DB_NAME" < "$ROOT/database/schema.sql"
    mysql_app "$DB_NAME" < "$ROOT/database/seed-demo.sql"
    (cd "$ROOT" && php bin/seed-demo-images.php >/dev/null && php bin/seed-demo-orders.php)
}

has_schema() {
    [ "$(mysql_app -N "$DB_NAME" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'orders'")" = "1" ]
}

print_accounts() {
    cat <<EOF

  Site:     http://127.0.0.1:$APP_PORT
  Studio:   http://127.0.0.1:$APP_PORT/admin/dashboard
  Password for every demo account: DemoPass-2026!
    admin@demo.test            Super Administrator
    designer@demo.test         Designer (orders, quotations, uploads)
    viewer.designer@demo.test  Designer, view only
    client@demo.test           Client: Acacia Coffee Roasters
  Test checklist: docs/TEST-CHECKLIST.md
  Press Ctrl+C to stop the site (MySQL keeps running; 'bin/local.sh stop' stops it).

EOF
}

command -v docker >/dev/null || { echo "Docker is needed for the local database." >&2; exit 1; }
command -v php >/dev/null || { echo "PHP 8.2 or newer is needed." >&2; exit 1; }

case "${1:-start}" in
    start)
        first_time_setup; load_env; start_mysql
        has_schema || load_demo_data
        print_accounts
        cd "$ROOT"
        exec php -S "127.0.0.1:$APP_PORT" -t public public/index.php
        ;;
    stop)
        docker stop "$CONTAINER" >/dev/null 2>&1 && echo "Local MySQL stopped. Data is kept." || echo "Local MySQL was not running."
        ;;
    reset)
        first_time_setup; load_env; start_mysql
        read -r -p "This deletes all local orders, accounts and uploaded files and reloads the demo data. Type 'reset' to continue: " answer
        [ "$answer" = "reset" ] || { echo "Cancelled."; exit 0; }
        docker exec -i "$CONTAINER" mysql -uroot -p"$DB_ROOT_PASS" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON \`$DB_NAME\`.* TO '$DB_USER'@'%';" 2>&1 | grep -v 'Using a password' || true
        rm -rf "$LOCAL/storage"; mkdir -p "$LOCAL/storage"
        load_demo_data
        echo "Done. Start the site with: bin/local.sh start"
        ;;
    backup)
        first_time_setup; load_env; start_mysql
        cd "$ROOT" && php bin/backup.php --dir="$LOCAL/backups"
        ;;
    *)
        echo "Usage: bin/local.sh start|stop|reset|backup" >&2
        exit 1
        ;;
esac
