#!/usr/bin/env bash
# Run from the repository root. No existing MySQL server or Compose volume is used.
set -euo pipefail
cd "$(dirname "$0")/.."
test ! -e .env && test ! -e .env.testing && test ! -e bootstrap/cache/config.php || {
  echo 'Use an isolated checkout without .env, .env.testing or cached configuration.' >&2
  exit 1
}
for cmd in docker php mysql mysqldump tar gzip openssl; do
  command -v "$cmd" >/dev/null || { echo "Missing $cmd" >&2; exit 1; }
done
umask 077
test -f vendor/autoload.php || { echo 'Run composer install first.' >&2; exit 1; }
unset DB_URL DB_SOCKET APP_CONFIG_CACHE APP_ROUTES_CACHE APP_DEBUG CAMPUSCARE_DEMO_PASSWORD
work=$(mktemp -d)
db=
cleanup() {
  if [[ -n "$db" ]]; then docker rm -fv "$db" >/dev/null; fi
  rm -rf -- "$work"
}
trap cleanup EXIT
export LARAVEL_STORAGE_PATH="$work/storage"
mkdir -p "$LARAVEL_STORAGE_PATH"/{app/private/reports,logs,framework/views,framework/sessions,framework/cache/data}
export APP_ENV=testing APP_DEBUG=false DB_CONNECTION=mysql DB_HOST=127.0.0.1
export DB_DATABASE=campuscare_integration_test DB_USERNAME=cc_integration
export APP_KEY="base64:$(openssl rand -base64 32)"
export BCRYPT_ROUNDS=4 CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
export DB_PASSWORD="$(openssl rand -hex 24)" MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
export MYSQL_USER="$DB_USERNAME" MYSQL_PASSWORD="$DB_PASSWORD" MYSQL_DATABASE="$DB_DATABASE"
db=$(docker run -d -p 127.0.0.1::3306 -e MYSQL_DATABASE -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_ROOT_PASSWORD mysql:8.4)
unset MYSQL_ROOT_PASSWORD MYSQL_PASSWORD MYSQL_USER MYSQL_DATABASE
DB_PORT=$(docker port "$db" 3306/tcp | cut -d: -f2)
[[ $DB_PORT =~ ^[0-9]+$ ]]
export DB_PORT
ready() {
  docker exec "$db" mysqladmin ping -h 127.0.0.1 --silent >/dev/null 2>&1
}
for i in {1..60}; do
  if ready; then break; fi
  sleep 2
done
ready
php scripts/verify-mysql84.php

# The verifier left the source empty. Rebuild it with the opt-in demonstration data.
php artisan migrate --no-interaction
php artisan db:seed --class=CampusDemoSeeder --no-interaction
php artisan db:seed --class=CampusDemoSeeder --no-interaction
target=campuscare_restore_integration
export CAMPUSCARE_RESTORE_USERNAME=cc_recovery
export CAMPUSCARE_RESTORE_PASSWORD="$(openssl rand -hex 24)"
root_query() {
  docker exec -i "$db" sh -ec 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql --batch --skip-column-names -u root'
}
photo="$LARAVEL_STORAGE_PATH/app/private/reports/probe.png"
php -r 'echo base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=");' > "$photo"
root_query <<SQL
CREATE DATABASE $target;
CREATE USER '$CAMPUSCARE_RESTORE_USERNAME'@'%' IDENTIFIED BY '$CAMPUSCARE_RESTORE_PASSWORD';
GRANT CREATE, SELECT, INSERT, ALTER, INDEX, REFERENCES, LOCK TABLES ON $target.* TO '$CAMPUSCARE_RESTORE_USERNAME'@'%';
USE $DB_DATABASE;
INSERT INTO attachments (issue_id, uploaded_by, filename, filepath, file_type, file_size)
SELECT id, reporter_id, 'probe.png', 'reports/probe.png', 'image/png', $(wc -c < "$photo") FROM issues ORDER BY id LIMIT 1;
SQL
test "$(root_query <<<"SELECT COUNT(*) FROM $DB_DATABASE.issues")" = 7

# Compare every data row, including history and hashed credentials, without printing the dump.
dump_rows() {
  docker exec "$db" sh -ec 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysqldump -u root --compact --no-create-info --skip-comments --set-gtid-purged=OFF --order-by-primary "$1"' sh "$1"
}
dump_rows "$DB_DATABASE" > "$work/source.sql"
id=$(php artisan campus:backup) || { echo "$id" >&2; exit 1; }
[[ $id =~ ^snapshot-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{12}$ ]]
snapshot="$LARAVEL_STORAGE_PATH/backups/$id"
restore=(php artisan campus:restore "$id" "$target" "--confirm=$id")
expect_refusal() {
  local reason=$1
  shift
  if "$@" > "$work/refused.log" 2>&1; then echo "Expected rejection: $reason" >&2; exit 1; fi
  grep -Fq "$reason" "$work/refused.log" || { echo "Unexpected rejection: $reason" >&2; exit 1; }
  echo "Refused as expected: $reason"
}
expect_refusal 'repeat it' php artisan campus:restore "$id" "$target"
expect_refusal 'separate campuscare_restore_' php artisan campus:restore "$id" "$DB_DATABASE" "--confirm=$id"
cp "$snapshot/database.sql.gz" "$work/original.gz"
printf x >> "$snapshot/database.sql.gz"
expect_refusal 'checksums do not match' "${restore[@]}"
mv "$work/original.gz" "$snapshot/database.sql.gz"
"${restore[@]}"
cmp "$photo" "$LARAVEL_STORAGE_PATH/backups/restored-$target/reports/probe.png"
dump_rows "$target" > "$work/restored.sql"
cmp "$work/source.sql" "$work/restored.sql"
expect_refusal 'empty database' "${restore[@]}"
dump_rows "$DB_DATABASE" > "$work/after.sql"
cmp "$work/source.sql" "$work/after.sql"
echo 'All 14 tables and private photo match after recovery. Source unchanged.'
