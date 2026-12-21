#!/usr/bin/env bash
# Run from this checkout with Playwright Core, Chromium, MariaDB and libfaketime.
# Example: FAKETIME_LIB=/usr/lib/faketime/libfaketime.so.1 scripts/test-cashier-journeys.sh B01 G12
# Without arguments, run the full desktop matrix. Does not use the development DB.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
export CHROMIUM_BIN="${CHROMIUM_BIN:-$(command -v chromium)}"
clock_lib="${FAKETIME_LIB:-/usr/lib/faketime/libfaketime.so.1}"
[[ -x "$CHROMIUM_BIN" && -f "$clock_lib" && -f vendor/autoload.php ]] || {
    echo 'Check CHROMIUM_BIN, FAKETIME_LIB and Composer dependencies.' >&2
    exit 1
}
node -e "require('playwright-core')"
[[ ! -f bootstrap/cache/config.php ]] || { echo 'Laravel config is cached. Use an uncached test checkout.' >&2; exit 1; }
work=$(mktemp -d /tmp/glasspos-browser.XXXXXXXX)
export JOURNEY_OUTPUT="${JOURNEY_OUTPUT:-$(mktemp -d /tmp/glasspos-proof.XXXXXXXX)}"
mkdir -p "$JOURNEY_OUTPUT" "$work/views"
echo "Desktop Chromium evidence in $JOURNEY_OUTPUT"
cleanup() {
    if [[ -n ${web_pid:-} ]]; then kill "$web_pid" 2>/dev/null || true; wait "$web_pid" || true; fi
    if [[ -n ${db_pid:-} ]]; then kill "$db_pid" 2>/dev/null || true; wait "$db_pid" || true; fi
    rm -rf -- "$work"
}
trap cleanup EXIT
trap 'exit 130' INT TERM
export APP_ENV=testing DB_CONNECTION=mysql DB_DATABASE=glasspos_browser DB_URL='' DB_HOST=localhost DB_PORT=1
export DB_SOCKET="$work/sock" DB_USERNAME=root DB_PASSWORD='' LOG_CHANNEL=stderr SESSION_DRIVER=file
export SESSION_LIFETIME=10080 CACHE_STORE=array BCRYPT_ROUNDS=4 QUEUE_CONNECTION=sync VIEW_COMPILED_PATH="$work/views"
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" APP_DEBUG=false
export JOURNEY_CLOCK="$work/clock" JOURNEY_RESET="$work/reset"
port=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0"); echo explode(":",stream_socket_get_name($s,false))[1];')
export APP_URL="http://127.0.0.1:$port"
mariadb-install-db --no-defaults --datadir="$work/db" --auth-root-authentication-method=normal > "$work/install.log"
mariadbd --no-defaults --datadir="$work/db" --socket="$DB_SOCKET" --skip-networking --pid-file="$work/pid" \
    --innodb-flush-log-at-trx-commit=2 > "$JOURNEY_OUTPUT/mariadb.log" 2>&1 &
db_pid=$!
for ((i=0;i<100;i++)); do
    mariadb-admin --no-defaults -S "$DB_SOCKET" -uroot ping >/dev/null 2>&1 && break
    sleep .1
done
mariadb --no-defaults -S "$DB_SOCKET" -uroot -e 'CREATE DATABASE glasspos_browser'
php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = $app['db']->connection();
if (!$app->environment('testing') || $db->getDatabaseName() !== 'glasspos_browser'
    || $db->selectOne('SELECT @@socket AS socket')->socket !== getenv('DB_SOCKET')
    || config('session.driver') !== 'file') {
    throw new RuntimeException('Refusing to migrate outside the private test database.');
}
PHP
php artisan migrate --force > "$JOURNEY_OUTPUT/migrations.log"
php scripts/fixtures/cashier-journeys.php
mariadb-dump --no-defaults -S "$DB_SOCKET" -uroot --skip-comments --skip-triggers --skip-add-locks glasspos_browser > "$work/shop.sql"
cat > "$JOURNEY_RESET" <<'RESET'
#!/usr/bin/env bash
set -eu
root=$(dirname "$0")
[[ "$DB_SOCKET" == "$root/sock" && "$DB_DATABASE" == glasspos_browser ]]
mariadb --no-defaults -S "$root/sock" -uroot glasspos_browser < "$root/shop.sql"
RESET
chmod 700 "$JOURNEY_RESET"
echo '+0d' > "$JOURNEY_CLOCK"
FAKETIME_TIMESTAMP_FILE="$JOURNEY_CLOCK" FAKETIME_NO_CACHE=1 FAKETIME_DONT_FAKE_MONOTONIC=1 LD_PRELOAD="$clock_lib" \
    php -d opcache.enable_cli=1 -d opcache.revalidate_freq=0 -S "127.0.0.1:$port" -t public > "$JOURNEY_OUTPUT/php.log" 2>&1 &
web_pid=$!
for ((i=0;i<100;i++)); do
    kill -0 "$web_pid"
    curl -fsS "$APP_URL/login" >/dev/null 2>&1 && break
    sleep .1
done
kill -0 "$web_pid"
node scripts/test-cashier-journeys.cjs "$@" 2>&1 | tee "$JOURNEY_OUTPUT/journeys.log"
