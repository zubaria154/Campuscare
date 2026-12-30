#!/usr/bin/env bash
# Run from the repository root. No existing MySQL server or Compose volume is used.
set -euo pipefail
test ! -e .env && test ! -e bootstrap/cache/config.php || {
  echo 'Use an isolated checkout without .env or cached configuration.' >&2
  exit 1
}
unset DB_URL DB_SOCKET
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1
export DB_DATABASE=campuscare_w2_test DB_USERNAME=week5
export APP_KEY="base64:$(openssl rand -base64 32)"
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
export DB_PASSWORD="$(openssl rand -hex 24)" MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
export MYSQL_USER="$DB_USERNAME" MYSQL_PASSWORD="$DB_PASSWORD" MYSQL_DATABASE="$DB_DATABASE"
db=$(docker run -d -p 127.0.0.1::3306 -e MYSQL_DATABASE -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_ROOT_PASSWORD mysql:8.4)
trap 'docker rm -fv "$db" >/dev/null' EXIT
export DB_PORT=$(docker port "$db" 3306/tcp | cut -d: -f2)
ready() {
  docker exec "$db" mysqladmin ping -h 127.0.0.1 --silent >/dev/null 2>&1
}
for i in {1..60}; do
  if ready; then break; fi
  sleep 2
done
ready
php scripts/verify-mysql84.php
