#!/bin/bash
# Runs the end-to-end suites in tests/e2e/ against a disposable MySQL 8.0 container, the PHP
# built-in web server and a stand-in mail server. Every suite starts from freshly loaded demo
# data. Everything it starts is stopped and removed when it finishes, even on Ctrl+C.
#
# Usage:
#   tests/run.sh                     run every suite
#   tests/run.sh 04 09               run only suites whose names start with these
#   VERBOSE=1 tests/run.sh           also print every passing check
#   KEEP_WORK=1 tests/run.sh         keep the work folder (server log, pages, mail) afterwards
#
# Needs: docker (able to run mysql:8.0), php 8.2+ with pdo_mysql, fileinfo and openssl, and curl.
# Ports (override if busy): E2E_APP_PORT=8099 E2E_DB_PORT=33061 E2E_SMTP_PORT=2525 E2E_SMTP_TLS_PORT=2526

set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd)
SUITES_DIR=$ROOT/tests/e2e

for tool in docker php curl; do
    command -v "$tool" >/dev/null || { echo "Missing required tool: $tool" >&2; exit 2; }
done
for extension in pdo_mysql fileinfo openssl; do
    php -m | grep -qix "$extension" || { echo "PHP extension missing: $extension" >&2; exit 2; }
done

APP_PORT=${E2E_APP_PORT:-8099}
DB_PORT=${E2E_DB_PORT:-33061}
SMTP_PLAIN_PORT=${E2E_SMTP_PORT:-2525}
SMTP_TLS_PORT=${E2E_SMTP_TLS_PORT:-2526}
for port in "$APP_PORT" "$DB_PORT" "$SMTP_PLAIN_PORT" "$SMTP_TLS_PORT"; do
    if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
        echo "Port $port is already in use. Stop what is using it or set the E2E_*_PORT variables." >&2
        exit 2
    fi
done

WORK_DIR=$(mktemp -d "${TMPDIR:-/tmp}/clarity-e2e.XXXXXX")
DB_CONTAINER=clarity-e2e-mysql-$$
DB_ROOT_PASSWORD=e2e-$(php -r 'echo bin2hex(random_bytes(8));')
DB_NAME=clarity_e2e
STORAGE=$WORK_DIR/storage
SMTP_DIR=$WORK_DIR/smtp
SERVER_PID=""
SMTP_PID=""

cleanup() {
    [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null
    [ -n "$SMTP_PID" ] && kill "$SMTP_PID" 2>/dev/null
    docker rm -f "$DB_CONTAINER" >/dev/null 2>&1
    if [ "${KEEP_WORK:-0}" = "1" ]; then
        echo "Work folder kept: $WORK_DIR"
    else
        rm -rf "$WORK_DIR"
    fi
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# The app and the suites read these.
export ROOT WORK_DIR DB_CONTAINER DB_ROOT_PASSWORD DB_NAME STORAGE SMTP_DIR SMTP_PLAIN_PORT SMTP_TLS_PORT
export BASE_URL=http://127.0.0.1:$APP_PORT
export DB_HOST=127.0.0.1 DB_PORT DB_USER=root DB_PASS=$DB_ROOT_PASSWORD
export STORAGE_PATH=$STORAGE APP_ENV=production APP_URL=$BASE_URL
export APP_KEY
APP_KEY=$(php -r 'echo bin2hex(random_bytes(32));')
export SMTP_HOST=127.0.0.1 SMTP_PORT=$SMTP_PLAIN_PORT SMTP_ENCRYPTION=none SMTP_USER=u SMTP_PASS=p SMTP_FROM=studio@demo.test

mysql_root() { docker exec -i "$DB_CONTAINER" mysql -uroot -p"$DB_ROOT_PASSWORD" --default-character-set=utf8mb4 "$@" 2>&1 | grep -v 'Using a password'; }

echo "Starting MySQL 8.0 container..."
docker run -d --name "$DB_CONTAINER" -e MYSQL_ROOT_PASSWORD="$DB_ROOT_PASSWORD" \
    -p "127.0.0.1:$DB_PORT:3306" mysql:8.0 >/dev/null || { echo "Could not start MySQL in Docker." >&2; exit 2; }
for _ in $(seq 1 90); do
    # The image starts a temporary server first; wait for the real one on port 3306.
    docker logs "$DB_CONTAINER" 2>&1 | grep -q "ready for connections.*port: 3306" && break
    sleep 2
done
docker logs "$DB_CONTAINER" 2>&1 | grep -q "ready for connections.*port: 3306" || { echo "MySQL did not start in time." >&2; exit 2; }
sleep 2

php "$SUITES_DIR/fake-smtp.php" "$SMTP_DIR" "$SMTP_PLAIN_PORT" "$SMTP_TLS_PORT" > "$WORK_DIR/smtp.log" 2>&1 &
SMTP_PID=$!
php -S "127.0.0.1:$APP_PORT" -t "$ROOT/public" "$ROOT/public/index.php" > "$WORK_DIR/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 30); do
    curl -s -o /dev/null "$BASE_URL/clarity/about" && grep -q ready "$WORK_DIR/smtp.log" && break
    sleep 0.5
done

# Fresh demo database and file store; "orders" also adds the demo order histories.
reset_data() {
    mysql_root -e "DROP DATABASE IF EXISTS $DB_NAME; CREATE DATABASE $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    mysql_root "$DB_NAME" < "$ROOT/database/schema.sql"
    mysql_root "$DB_NAME" < "$ROOT/database/seed-demo.sql"
    rm -rf "$STORAGE" "$SMTP_DIR/mail" "$SMTP_DIR/fail"; mkdir -p "$STORAGE" "$SMTP_DIR/mail"
    (cd "$ROOT" && php bin/seed-demo-images.php >/dev/null) || return 1
    if [ "${1:-}" = "orders" ]; then
        (cd "$ROOT" && php bin/seed-demo-orders.php >/dev/null) || return 1
    fi
}

TOTAL_PASS=0; TOTAL_FAIL=0; FAILED_SUITES=()
for suite in "$SUITES_DIR"/[0-9][0-9]-*.sh; do
    name=$(basename "$suite" .sh)
    if [ $# -gt 0 ]; then
        selected=0
        for prefix in "$@"; do [[ $name == "$prefix"* ]] && selected=1; done
        [ $selected = 1 ] || continue
    fi
    if ! reset_data "$([[ $name == 10-* ]] && echo orders)"; then
        echo "FAIL $name: could not load demo data"; TOTAL_FAIL=$((TOTAL_FAIL+1)); FAILED_SUITES+=("$name"); continue
    fi
    output=$(bash "$suite" 2>&1)
    if [ "${VERBOSE:-0}" = "1" ]; then echo "$output"; else echo "$output" | grep '^FAIL' | sed 's/^/  /'; fi
    result=$(echo "$output" | grep -E '^RESULT:' | tail -1)
    passed=$(echo "$result" | sed -E 's/RESULT: ([0-9]+) passed.*/\1/'); failed=$(echo "$result" | sed -E 's/.* ([0-9]+) failed/\1/')
    if [ -z "$result" ]; then
        echo "$name: did not finish"; failed=1; passed=0
    fi
    printf '%-28s %4s passed, %s failed\n' "$name" "$passed" "$failed"
    TOTAL_PASS=$((TOTAL_PASS+passed)); TOTAL_FAIL=$((TOTAL_FAIL+failed))
    [ "$failed" != "0" ] && FAILED_SUITES+=("$name")
done

# Any PHP warning or error during the run counts as a failure, even if every check passed.
if grep -qiE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)|Uncaught' "$WORK_DIR/server.log"; then
    echo "PHP warnings or errors in the server log:"
    grep -iE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)|Uncaught' "$WORK_DIR/server.log" | head -20 | sed 's/^/  /'
    TOTAL_FAIL=$((TOTAL_FAIL+1)); FAILED_SUITES+=("server log")
fi

echo
echo "TOTAL: $TOTAL_PASS passed, $TOTAL_FAIL failed"
if [ "$TOTAL_FAIL" -gt 0 ]; then
    echo "Failed: ${FAILED_SUITES[*]}"
    exit 1
fi
