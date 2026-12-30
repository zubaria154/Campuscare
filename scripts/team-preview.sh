#!/usr/bin/env bash
# Isolated Codespaces rehearsal. Never changes GitHub port visibility.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

render_gateway() {
  sed -e '/^    location = \/api-docs /d' -e '/^    location \^~ \/api-docs\//,/^    }/d' \
    -e '/^server {/a\    location = /api-docs { return 404; }\n    location ^~ /api-docs/ { return 404; }\n    add_header X-Robots-Tag "noindex, nofollow" always;\n    access_log off;' \
    -e 's/proxy_set_header Host $http_host;/proxy_set_header Host '"$host"';\n        proxy_set_header Authorization "";/' \
    -e '/include fastcgi_params;/a\        fastcgi_param HTTPS on;\n        fastcgi_param HTTP_HOST '"$host"';' \
    -e 's/fastcgi_param HTTP_AUTHORIZATION .*/fastcgi_param HTTP_AUTHORIZATION "";/' \
    docker/nginx.conf | awk -v host="$host" '
    NR == FNR {
      if ($1 == "add_header") {
        gsub(/\$http_host/, host)
        headers = headers "    " $0 ORS
        seen[$2] = 1
      }
      next
    }
    { print }
    /^server [{]$/ { printf "%s", headers }
    END {
      if (!seen["Content-Security-Policy"] || !seen["Permissions-Policy"] ||
          !seen["X-Frame-Options"]) exit 1
    }
  ' docker/tls.conf -
}

# Render a disposable fixture without opening a port or reading any secrets.
if [[ ${1:-} == render-test ]]; then
  host=campus-test-8081.app.github.dev
  render_gateway
  exit 0
fi

[[ ${CODESPACES:-} == true && ${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-} == app.github.dev ]]
[[ ${CODESPACE_NAME:-} =~ ^[a-z0-9-]+$ ]]
host="$CODESPACE_NAME-8081.app.github.dev"
root="$HOME/.campuscare-team"
project=campuscare-team
stack() { docker compose --env-file .env -p "$project" -f compose.yaml -f team.yaml "$@"; }
mode=${1:-check}
if [[ $mode == init ]]; then
  # Refuse to replace any files or attach volumes left from an earlier run.
  [[ -z $(docker volume ls -q --filter "label=com.docker.compose.project=$project") ]]
  mkdir -m 700 "$root"
  # Non-root container processes need to read tracked code, never the local secrets.
  git archive HEAD | (
    umask 022
    tar -x -C "$root"
  )
  git rev-parse HEAD >"$root/revision"
  cd "$root"
  sed -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
    -e "s/^DB_PASSWORD=.*/DB_PASSWORD=$(openssl rand -hex 24)/" \
    -e "s/^MYSQL_ROOT_PASSWORD=.*/MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)/" \
    -e 's/^APP_ENV=.*/APP_ENV=staging/' \
    -e "s|^APP_URL=.*|APP_URL=https://$host|" \
    -e "s/^SANCTUM_STATEFUL_DOMAINS=.*/SANCTUM_STATEFUL_DOMAINS=$host/" .env.example >.env
  printf '%s\n' SESSION_SECURE_COOKIE=true SESSION_HTTP_ONLY=true SESSION_SAME_SITE=lax >>.env
  mode=start
fi
cd "$root"
grep -Fxq "APP_URL=https://$host" .env
grep -Fxq APP_DEBUG=false .env
grep -Fxq APP_ENV=staging .env
grep -Fxq SESSION_SECURE_COOKIE=true .env
if [[ $mode == start || $mode == login-only ]]; then
  cat >team.yaml <<'YAML'
services:
  web:
    ports: !override
      - "127.0.0.1:8081:80"
    volumes:
      - ./.env.gateway:/etc/nginx/conf.d/default.conf:ro
YAML
  render_gateway >.env.gateway.new
  mv .env.gateway.new .env.gateway
fi
case "$mode" in
  login-only)
    stack config --quiet
    stack run --no-deps --rm web nginx -t
    stack up -d --no-deps --no-build --force-recreate web
    ;;

  start)
    stack config --quiet
    stack up -d --build --wait
    stack exec -T web nginx -t
    stack exec -T api php artisan migrate --force
    ;;
  stop)
    stack stop
    exit
    ;;
  check) ;;
  *)
    echo 'Use init, start, login-only, check or stop.' >&2
    exit 2
    ;;
esac
base=http://127.0.0.1:8081
verify() {
  local expected=$1 path=$2 actual
  shift 2
  actual=$(curl --retry 5 --retry-all-errors --retry-delay 1 --silent --show-error --max-time 10 --output /dev/null --write-out '%{http_code}' "$@" "$base$path")
  echo "$path -> $actual (expected $expected)"
  [[ $actual == "$expected" ]]
}
verify 200 /
headers=$(curl -fsS -D - -o /dev/null "$base/")
grep -Fiq "wss://$host" <<<"$headers"
grep -Fiq 'Permissions-Policy: geolocation=(), microphone=()' <<<"$headers"
grep -Fiq 'X-Frame-Options: DENY' <<<"$headers"
verify 200 /up
verify 404 /api-docs/
verify 204 /sanctum/csrf-cookie
for path in me issues students operations/accounts; do
  verify 401 "/api/v1/$path" -H 'Accept: application/json'
done
stack ps --format '{{.Service}} {{.State}}'
echo "Login-only rehearsal verified locally. Visibility is managed separately."
