#!/usr/bin/env bash
# Private GitHub Codespaces preview. No repository hook starts a machine or builds on open.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
mode=${1:-}
case "$mode" in
  check)
    name=campus-preview-test
    domain=app.github.dev
    ;;
  start | admin | rehearsal | stop)
    [[ ${CODESPACES:-} == true ]] || {
      echo 'Use a dedicated private Codespace.' >&2
      exit 1
    }
    name=${CODESPACE_NAME:?Missing Codespace name}
    domain=${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:?Missing forwarding domain}
    ;;
  *)
    echo 'Usage: bash scripts/preview.sh check|start|admin|rehearsal|stop' >&2
    exit 2
    ;;
esac
[[ "$name" =~ ^[a-z0-9-]+$ && "$domain" == app.github.dev ]] || {
  echo 'Unexpected forwarding host.' >&2
  exit 1
}
host="$name-8080.$domain"
settings() {
  sed -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
    -e "s/^DB_PASSWORD=.*/DB_PASSWORD=$(openssl rand -hex 24)/" \
    -e "s/^MYSQL_ROOT_PASSWORD=.*/MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)/" \
    -e 's/^APP_ENV=.*/APP_ENV=staging/' \
    -e "s|^APP_URL=.*|APP_URL=https://$host|" \
    -e "s/^SANCTUM_STATEFUL_DOMAINS=.*/SANCTUM_STATEFUL_DOMAINS=$host/" .env.example
  printf '%s\n' 'SESSION_SECURE_COOKIE=true' 'SESSION_HTTP_ONLY=true' 'SESSION_SAME_SITE=lax' 'COMPOSE_PROJECT_NAME=campuscare-preview'
}
gateway() {
  # The forwarding proxy may change Host. Pin the upstream relay to the one configured external origin.
  sed -e 's/proxy_set_header Host $http_host;/proxy_set_header Host '"$host"';/' \
    -e '/include fastcgi_params;/a\        fastcgi_param HTTPS on;\n        fastcgi_param HTTP_HOST '"$host"';' \
    docker/nginx.conf
}
verify() {
  grep -Fxq "APP_URL=https://$host" "$1" || return 1
  grep -Fxq "SANCTUM_STATEFUL_DOMAINS=$host" "$1" || return 1
  grep -Fxq 'APP_ENV=staging' "$1" || return 1
  grep -Fxq 'APP_DEBUG=false' "$1" || return 1
  grep -Fxq 'SESSION_SECURE_COOKIE=true' "$1" || return 1
  grep -Fxq 'COMPOSE_PROJECT_NAME=campuscare-preview' "$1" || return 1
  grep -Eq '^APP_KEY=base64:.{44}$' "$1" || return 1
  grep -Eq '^DB_PASSWORD=[0-9a-f]{48}$' "$1" || return 1
  grep -Eq '^MYSQL_ROOT_PASSWORD=[0-9a-f]{48}$' "$1" || return 1
}
if [[ "$mode" == check ]]; then
  tmp=$(mktemp -d)
  trap 'rm -f "$tmp/settings" "$tmp/gateway"; rmdir "$tmp"' EXIT
  settings >"$tmp/settings"
  verify "$tmp/settings"
  gateway >"$tmp/gateway"
  grep -Fq "proxy_set_header Host $host;" "$tmp/gateway"
  grep -Fq "fastcgi_param HTTP_HOST $host;" "$tmp/gateway"
  echo 'PASS: private preview configuration rendered without touching the checkout'
  exit 0
fi
stack() { docker compose -p campuscare-preview -f compose.yaml -f compose.preview.yaml "$@"; }
if [[ "$mode" == start && ! -e .env ]]; then
  (
    set -C
    settings >.env
  )
fi
[[ -f .env && ! -L .env ]] || {
  echo 'Missing a dedicated preview environment.' >&2
  exit 1
}
verify .env || {
  echo 'Use a clean checkout and keep existing settings intact.' >&2
  exit 1
}
case "$mode" in
  stop) stack stop ;;
  rehearsal) stack exec api php artisan campus:rehearsal ;;
  admin)
    read -rp 'First administrator email: ' email
    stack exec api php artisan campus:first-admin "$email"
    ;;
  start)
    [[ ! -L .env.preview-nginx ]] || exit 1
    gateway >.env.preview-nginx
    stack config --quiet
    stack up --build -d
    stack exec -T web nginx -t
    stack exec -T api php artisan migrate --force
    curl -fsS --retry 5 --retry-connrefused http://127.0.0.1:8080/up >/dev/null
    echo "Local health check passed. Keep port 8080 Private. Verify https://$host in your signed-in browser."
    ;;
esac
