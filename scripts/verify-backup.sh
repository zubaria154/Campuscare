#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
snapshot=${1:?Provide the snapshot directory printed by backup.sh}
[[ -d "$snapshot" && -f "$snapshot/SHA256SUMS" ]]
(cd "$snapshot" && sha256sum -c SHA256SUMS)
work=$(mktemp -d)
db=''
cleanup() {
  if [[ -n "$db" ]]; then docker rm -fv "$db" >/dev/null; fi
  rm -rf -- "$work"
}
trap cleanup EXIT
# Restore only into a fresh, unexposed container. Never connect to the source for writes.
export MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
db=$(docker run --rm -d --network none -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE=verification mysql:8.4)
query() {
  docker exec -i "$db" sh -ec 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql --protocol=TCP -h127.0.0.1 -uroot -NB verification'
}
for n in {1..90}; do
  if query <<<'SELECT 1' >/dev/null 2>&1; then break; fi
  sleep 1
done
gzip -dc "$snapshot/database.sql.gz" | query
tar --no-same-owner --no-same-permissions -xzf "$snapshot/uploads.tar.gz" -C "$work"
query <<<'SELECT filepath, file_size FROM attachments' >"$work/attachment-list"
while IFS=$'\t' read -r path bytes; do
  [[ "$path" =~ ^reports/[a-zA-Z0-9._-]+$ && -f "$work/$path" ]]
  [[ "$(stat -c %s "$work/$path")" == "$bytes" ]]
done <"$work/attachment-list"
# Compare row counts with the quiet source only during the disposable CI drill.
sql='SELECT (SELECT COUNT(*) FROM users), (SELECT COUNT(*) FROM issues), (SELECT COUNT(*) FROM issue_history), (SELECT COUNT(*) FROM comments), (SELECT COUNT(*) FROM attachments), (SELECT COUNT(*) FROM feedback), (SELECT COUNT(*) FROM bookmarks), (SELECT COUNT(*) FROM notifications), (SELECT COUNT(*) FROM audit_logs), (SELECT COUNT(*) FROM categories), (SELECT COUNT(*) FROM departments), (SELECT COUNT(*) FROM settings)'
actual=$(query <<<"$sql")
if [[ "${COMPARE_LIVE:-0}" == 1 ]]; then
  expected=$(docker compose exec -T db sh -ec 'export MYSQL_PWD="$MYSQL_PASSWORD"; exec mysql -u "$MYSQL_USER" -NB "$MYSQL_DATABASE"' <<<"$sql")
  [[ "$actual" == "$expected" ]]
  [[ -s "$work/attachment-list" ]]
  while IFS=$'\t' read -r path bytes; do
    docker compose exec -T api cat "/var/www/html/storage/app/private/$path" | cmp - "$work/$path"
  done <"$work/attachment-list"
fi
printf 'PASS: disposable MySQL restore and attachment checks, table counts %s\n' "$actual"
