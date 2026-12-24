#!/usr/bin/env bash
# Run from a disposable JobPortal checkout: never point at real data.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

die() { printf 'BLOCKED: %s\n' "$*" >&2; exit 1; }
[[ "${JOBPORTAL_PHASE5_GATE:-}" == "1" ]] || die "Set JOBPORTAL_PHASE5_GATE=1 after preparing isolated test databases."
command -v php >/dev/null || die "PHP CLI unavailable."
[[ -f artisan && -f vendor/autoload.php ]] || die "Run composer install in a full Laravel checkout."
[[ -f phpunit.xml ]] || die "Missing PHPUnit configuration."
[[ ! -f bootstrap/cache/config.php ]] || die "Cached config present. Clear it in the disposable checkout."
[[ ! -f storage/framework/down ]] || die "Checkout is in maintenance mode."

# No production config or shared DB credentials. Require two previously empty databases.
: "${GATE_FEATURE_DB:?Set a disposable MySQL database ending _feature_test}"
: "${GATE_RACE_DB:?Set a different disposable MySQL database ending _race_test}"
: "${GATE_MYSQL_USER:?Set a dedicated MySQL test user (not root)}"
: "${GATE_MYSQL_PASSWORD:?Set the password for that restricted test user}"
[[ "$GATE_FEATURE_DB" =~ ^[A-Za-z0-9_]+_feature_test$ ]] || die "Invalid feature DB name."
[[ "$GATE_RACE_DB" =~ ^[A-Za-z0-9_]+_race_test$ ]] || die "Invalid race DB name."
[[ "$GATE_MYSQL_USER" != root ]] || die "Use a test user restricted to the two empty schemas."
[[ "$GATE_FEATURE_DB" != "$GATE_RACE_DB" ]] || die "Feature and race DBs must be separate."
php -r 'foreach (["pdo_sqlite", "pdo_mysql", "pcntl"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }'

export APP_ENV=testing APP_DEBUG=false
export APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
export APP_URL=http://localhost
export APP_MAINTENANCE_DRIVER=file CACHE_STORE=array SESSION_DRIVER=array
export MAIL_MAILER=array RECRUITMENT_CONFIRMATION_MAILER=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null
export BCRYPT_ROUNDS=4 DB_URL= DB_SOCKET= DB_FOREIGN_KEYS=true
export DB_HOST=127.0.0.1 DB_PORT="${GATE_MYSQL_PORT:-3306}"
export DB_USERNAME="$GATE_MYSQL_USER" DB_PASSWORD="$GATE_MYSQL_PASSWORD"
export DB_CONNECTION=sqlite DB_DATABASE=:memory:

# Fail closed on effective connection/config mismatch, before migrations or tests.
# Reject a nonempty MySQL schema even if its name has a valid test suffix.
preflight() {
    php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
$expected = getenv('DB_DATABASE');
if (!$app->environment('testing') || $app->configurationIsCached()
    || $db->getDriverName() !== getenv('DB_CONNECTION')
    || $db->getDatabaseName() !== $expected) {
    fwrite(STDERR, "BLOCKED: effective application environment or database mismatch.\n");
    exit(1);
}
if ($db->getDriverName() === 'mysql') {
    $row = $db->selectOne('SELECT DATABASE() AS db_name, VERSION() AS server_version, (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()) AS table_count');
    if (stripos($row->server_version, 'MariaDB') !== false) {
        fwrite(STDERR, "BLOCKED: the roadmap requires real MySQL, not MariaDB.\n");
        exit(1);
    }
    if ($row->db_name !== $expected || (int) $row->table_count !== 0) {
        fwrite(STDERR, "BLOCKED: MySQL target is not the expected empty disposable database.\n");
        exit(1);
    }
}
echo "Verified disposable {$db->getDriverName()} database: {$expected}\n";
PHP
}

# Check both MySQL databases before any database writes.
DB_CONNECTION=mysql DB_DATABASE="$GATE_FEATURE_DB" preflight
DB_CONNECTION=mysql DB_DATABASE="$GATE_RACE_DB" preflight

echo "=== 1/3 Full SQLite regression suite ==="
preflight
php artisan test

echo "=== 2/3 Full MySQL regression suite ==="
export DB_CONNECTION=mysql DB_DATABASE="$GATE_FEATURE_DB"
preflight
php artisan test

echo "=== 3/3 Real MySQL application contention ==="
export DB_DATABASE="$GATE_RACE_DB"
preflight
php artisan migrate --force
JOBPORTAL_MYSQL_RACE_TEST=1 php tests/Support/mysql-application-race.php

printf '\nPASS: all three gate stages exited successfully. Review test skips and complete manual browser smoke checks before Phase 5.\n'
