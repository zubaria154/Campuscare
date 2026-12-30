#!/usr/bin/env bash
# Use only on a disposable GitHub-hosted runner. All volumes use a unique name.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${CI:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted ]]
work=$(mktemp -d)
project="ccfresh-$(openssl rand -hex 8)"
export CAMPUS_HOST=127.0.0.1 CAMPUS_PORT=8444 CAMPUS_SUFFIX=:8444 CAMPUS_BIND=127.0.0.1 CAMPUS_CERT_DIR="$work"
for service in api web worker live; do
  image=$(docker compose images -q "$service" | head -1)
  test -n "$image"
  docker tag "$image" "$project-$service:latest"
done
fresh() { docker compose -p "$project" -f compose.yaml -f compose.staging.yaml "$@"; }
cleanup() {
  fresh down --volumes || true
  rm -f "$work/fullchain.pem" "$work/privkey.pem"
  rmdir "$work"
}
trap cleanup EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=127.0.0.1 -addext subjectAltName=IP:127.0.0.1 \
  -keyout "$work/privkey.pem" -out "$work/fullchain.pem" 2>/dev/null
CAMPUS_PIN=$(openssl x509 -in "$work/fullchain.pem" -pubkey -noout | openssl pkey -pubin -outform DER | openssl dgst -sha256 -binary | openssl base64 -A)
export CAMPUS_PIN
fresh up -d --no-build
fresh exec -T api php artisan migrate --force
for role in STUDENT STAFF ADMIN; do
  key="CYPRESS_${role}_PASSWORD"
  value=$(openssl rand -hex 24)
  echo "::add-mask::$value"
  export "$key=$value"
done
if printf '%s\n' "$CYPRESS_STUDENT_PASSWORD" "$CYPRESS_STUDENT_PASSWORD" "$CYPRESS_ADMIN_PASSWORD" | fresh exec -T api php artisan campus:rehearsal --from-stdin; then exit 1; fi
printf '%s\n' "$CYPRESS_STUDENT_PASSWORD" "$CYPRESS_STAFF_PASSWORD" "$CYPRESS_ADMIN_PASSWORD" | fresh exec -T api php artisan campus:rehearsal --from-stdin
if fresh exec -T api php artisan campus:rehearsal --from-stdin </dev/null; then exit 1; fi
curl -fsS --retry 6 --retry-connrefused --cacert "$work/fullchain.pem" https://127.0.0.1:8444/up >/dev/null
FRESH_DEMO=1 node frontend/trio.mjs
echo 'PASS: fresh staging installation and three independent credentials without sample reports'
