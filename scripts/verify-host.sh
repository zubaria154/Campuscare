#!/usr/bin/env bash
# Read-only acceptance of an existing CampusCare staging host. Does not provision cloud resources.
set -euo pipefail
host=${1:?Supply the bare DNS name of the authorized CampusCare staging site}
[[ "$host" =~ ^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?)+$ ]] || {
  echo 'A bare DNS name is required.' >&2
  exit 2
}
base="https://$host"
probe() { curl --proto '=https' --connect-timeout 8 --max-time 25 --silent --show-error "$@"; }
require_code() {
  local path=$1 expected=$2 actual
  actual=$(probe -H 'Accept: application/json' -o /dev/null -w '%{http_code}' "$base$path")
  [[ "$actual" == "$expected" ]] || {
    echo "Unexpected HTTP status $actual on $path" >&2
    return 1
  }
  echo "PASS $path HTTP $actual"
}
require_code /up 200
require_code / 200
require_code /api/v1/me 401
require_code /api-docs/ 200
page=$(probe --fail "$base/")
[[ "$page" == *CampusCare* && "$page" == *'/assets/'* ]] || {
  echo 'Application entry missing.' >&2
  exit 1
}
headers=$(probe -D - -o /dev/null -H 'Accept: application/json' "$base/api/v1/me" | tr -d '\r')
grep -Eiq '^cache-control:.*no-store' <<<"$headers"
grep -Eiq '^x-content-type-options: *nosniff' <<<"$headers"
echo 'PASS HTTPS, application shell and private response headers. Interactive role checks still required.'
