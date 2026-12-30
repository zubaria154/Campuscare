#!/usr/bin/env bash
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${CI:-} == true ]]
export CAMPUS_HOST=127.0.0.1 CAMPUS_BIND=127.0.0.1 CAMPUS_PORT=8443 CAMPUS_SUFFIX=:8443
CAMPUS_CERT_DIR=$(mktemp -d)
export CAMPUS_CERT_DIR
trap 'rm -f "$CAMPUS_CERT_DIR/fullchain.pem" "$CAMPUS_CERT_DIR/privkey.pem"; rmdir "$CAMPUS_CERT_DIR"' EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=127.0.0.1 -addext subjectAltName=IP:127.0.0.1 \
  -keyout "$CAMPUS_CERT_DIR/privkey.pem" -out "$CAMPUS_CERT_DIR/fullchain.pem" 2>/dev/null
CAMPUS_PIN=$(openssl x509 -in "$CAMPUS_CERT_DIR/fullchain.pem" -pubkey -noout | openssl pkey -pubin -outform DER | openssl dgst -sha256 -binary | openssl base64 -A)
export CAMPUS_PIN
staging() { docker compose -f compose.yaml -f compose.staging.yaml "$@"; }
staging config --quiet
staging up -d --no-build
staging exec -T web nginx -t
if staging exec -T api php artisan campus:first-admin blocked@example.org --no-interaction; then exit 1; fi
curl -fsS --retry 6 --retry-connrefused --cacert "$CAMPUS_CERT_DIR/fullchain.pem" https://127.0.0.1:8443/up >/dev/null
test "$(curl -s -o /dev/null -w '%{http_code}' --cacert "$CAMPUS_CERT_DIR/fullchain.pem" -H 'Host: invalid.example' https://127.0.0.1:8443/up)" = 421
asset=$(curl -fsS --cacert "$CAMPUS_CERT_DIR/fullchain.pem" https://127.0.0.1:8443/ | grep -oE '/assets/[^"]+\.js' | head -1)
[[ "$asset" == /assets/*.js ]]
url="https://127.0.0.1:8443$asset"
plain=$(curl -fsS --cacert "$CAMPUS_CERT_DIR/fullchain.pem" -o /dev/null -w '%{size_download}' "$url")
packed=$(curl -fsS --cacert "$CAMPUS_CERT_DIR/fullchain.pem" -H 'Accept-Encoding: gzip' -o /dev/null -w '%{size_download}' "$url")
test "$packed" -lt "$plain"
echo "METRIC: main JS bytes original $plain gzip $packed"
cd frontend
node tls.mjs
# Only the isolated CI stack is reset between browser scenarios.
cd ..
staging exec -T api php artisan cache:clear
cd frontend
node trio.mjs
