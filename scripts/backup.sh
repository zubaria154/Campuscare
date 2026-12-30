#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
mkdir -p backups
snapshot=$(mktemp -d "backups/snapshot-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
# No completion marker is written for a partial backup.
docker compose exec -T db sh -ec '
  export MYSQL_PWD="$MYSQL_PASSWORD"
  exec mysqldump -u "$MYSQL_USER" --no-tablespaces --set-gtid-purged=OFF --single-transaction --quick --hex-blob --skip-lock-tables --skip-comments "$MYSQL_DATABASE"
' | gzip >"$snapshot/database.sql.gz"
docker compose exec -T api tar -C /var/www/html/storage/app/private -cf - . | gzip >"$snapshot/uploads.tar.gz"
(
  cd "$snapshot"
  gzip -t database.sql.gz uploads.tar.gz
  sha256sum database.sql.gz uploads.tar.gz >SHA256SUMS
)
printf '%s\n' "$snapshot"
