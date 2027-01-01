#!/usr/bin/env bash
# No connection to an existing database. Start in a fresh checkout after composer install.
set -euo pipefail
cd "$(dirname "$0")/../.."
umask 077
[[ ! -e .env && ! -e bootstrap/cache/config.php && -f vendor/autoload.php ]] || {
  echo 'Use a clean checkout with vendor installed, no .env and no cached configuration.' >&2; exit 1
}
case "${1:-}" in ''|--sqlite) ;; *) echo "Usage: bash docs/paul/verify.sh [--sqlite]" >&2; exit 1;; esac
work=$(mktemp -d)
db=
server=
cleanup() {
  if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
  if [[ -n "$db" ]]; then docker rm -fv "$db" >/dev/null; fi
  rm -rf -- "$work"
}
trap cleanup EXIT
export APP_ENV=local APP_URL=http://127.0.0.1:8184 APP_DEBUG=false LOG_CHANNEL=stderr
export LARAVEL_STORAGE_PATH="$work/storage" SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync
mkdir -p "$LARAVEL_STORAGE_PATH"/{app/private/reports,framework/views,framework/sessions,framework/cache/data,logs}
unset DB_URL DB_SOCKET APP_CONFIG_CACHE APP_ROUTES_CACHE CAMPUSCARE_DEMO_PASSWORD
php -r '$s = @stream_socket_server("tcp://127.0.0.1:8184"); if (!$s) {fwrite(STDERR, "Port 8184 unavailable. Stop the local demo first.\n"); exit(1);}'
router=public/index.php
extra=()
if [[ ${CHECK_SWAGGER_UI:-0} == 1 ]]; then
  router=docs/paul/swagger.php
  extra=(swagger-ui-dist@5.36.0 playwright-core@1.66.1)
  export SWAGGER_UI_DIST="$work/node_modules/swagger-ui-dist"
fi
npm install --prefix "$work" --no-save --no-audit --no-fund --ignore-scripts \
  newman@6.2.3 @apidevtools/swagger-parser@12.1.0 ajv@8.21.0 ajv-formats@3.0.1 ${extra[@]+"${extra[@]}"}
export APP_KEY="base64:$(openssl rand -base64 32)"
if [[ ${1:-} == --sqlite ]]; then
  export DB_CONNECTION=sqlite DB_DATABASE="$work/test.sqlite"
  touch "$DB_DATABASE"
else
  export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=campuscarehandoff DB_USERNAME=cc_handoff
  export DB_PASSWORD="$(openssl rand -hex 24)"
  export MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
  db=$(docker run -d -e MYSQL_ROOT_PASSWORD -p 127.0.0.1::3306 mysql:8.4)
  unset MYSQL_ROOT_PASSWORD
  export DB_PORT
  DB_PORT=$(docker port "$db" 3306/tcp | cut -d: -f2)
  [[ "$DB_PORT" =~ ^[0-9]+$ ]]
  for i in {1..60}; do
    if docker exec "$db" mysqladmin ping -h 127.0.0.1 --silent >/dev/null 2>&1; then break; fi
    sleep 2
  done
  # The host connects through the container bridge. Only loopback exposes the temporary port.
  docker exec -i "$db" sh -ec 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql -u root' <<SQL
CREATE DATABASE campuscarehandoff CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cc_handoff'@'%' IDENTIFIED BY '$DB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON campuscarehandoff.* TO 'cc_handoff'@'%';
SQL
fi

php docs/paul/check-data.php empty
php artisan migrate --no-interaction
php artisan migrate:status
demo=$(openssl rand -hex 20)
CAMPUSCARE_DEMO_PASSWORD="$demo" php artisan db:seed --class=CampusDemoSeeder --no-interaction
php docs/paul/check-data.php seeded
php artisan route:list --path=api/v1 --json > "$work/routes.json"
# #27 can sign its own channel locally. Discard any queued pushes and use no external service.
export CHECK_REALTIME=0 BROADCAST_CONNECTION=null
if [[ -f app/Http/Controllers/NotificationController.php ]]; then
  export CHECK_REALTIME=1 BROADCAST_CONNECTION=pusher QUEUE_CONNECTION=null
  export PUSHER_APP_ID=123 PUSHER_APP_KEY=local PUSHER_APP_CLUSTER=mt1
  export PUSHER_APP_SECRET="$(openssl rand -hex 32)" PUSHER_HOST=127.0.0.1 PUSHER_PORT=1
  php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!(app("queue")->connection() instanceof Illuminate\Queue\NullQueue)) exit(1);'
fi
php -d variables_order=EGPCS -S 127.0.0.1:8184 -t public "$router" >"$work/http.log" 2>&1 &
server=$!
sleep 1
curl -fsS --retry 5 --retry-connrefused --retry-delay 1 "$APP_URL/api/v1/health"
echo
kill -0 "$server"
# Exercise actual HTTP headers without Swagger's JSON preference or an AJAX hint.
for accept in '*/*' ''; do
  result=$(curl -sS -o "$work/guest.json" -w '%{http_code} %{content_type}' \
    -H "Accept: $accept" "$APP_URL/api/v1/issues")
  echo "Guest GET /issues with Accept ${accept:-omitted} returned $result"
  [[ "${result%%;*}" == "401 application/json" ]]
  php -r '$body = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    exit(($body["message"] ?? null) === "Unauthenticated." ? 0 : 1);' "$work/guest.json"
done
# Pass only a temporary classroom password to the runner. No report containing tokens is saved.
(
  unset APP_KEY DB_PASSWORD PUSHER_APP_SECRET
  export NODE_PATH="$work/node_modules"
  if [[ ${CHECK_SWAGGER_UI:-0} == 1 ]]; then
    if ! node docs/paul/swagger-smoke.cjs "$work/routes.json"; then
      # Only guest requests have run. Print exception classes, never raw logs.
      grep -Eo '[[:alnum:]_]+(Exception|Error)' "$work/http.log" | sort -u | head || true
      exit 1
    fi
  fi
  CAMPUSCARE_DEMO_PASSWORD="$demo" node docs/paul/contract.cjs "$work"
)
php docs/paul/check-data.php after
