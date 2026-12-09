#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/infra/docker/docker-compose.yml}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/docker/.env}"
BACKUP_DIR="${BACKUP_DIR:-$ROOT_DIR/backups}"
AGE_RECIPIENT="${AGE_RECIPIENT:-}"

if [[ -z "$AGE_RECIPIENT" ]]; then
  echo "AGE_RECIPIENT is required (age public recipient)." >&2
  exit 2
fi
command -v docker >/dev/null || { echo "docker is required." >&2; exit 2; }
command -v age >/dev/null || { echo "age is required." >&2; exit 2; }
command -v gzip >/dev/null || { echo "gzip is required." >&2; exit 2; }
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
archive="$BACKUP_DIR/profitlens-mysql-$timestamp.sql.gz.age"
tmp="$archive.tmp"
trap 'rm -f "$tmp"' EXIT

docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" exec -T mysql sh -ec \
  'exec mysqldump --user=root --password="$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 profitlens' \
  | gzip -9 \
  | age --recipient "$AGE_RECIPIENT" --output "$tmp"

test -s "$tmp"
mv "$tmp" "$archive"
chmod 600 "$archive"
sha256sum "$archive" > "$archive.sha256"
chmod 600 "$archive.sha256"
echo "Encrypted backup created: $archive"
echo "Checksum: $archive.sha256"
