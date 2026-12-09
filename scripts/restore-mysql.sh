#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/infra/docker/docker-compose.yml}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/docker/.env}"
BACKUP_FILE="${1:-}"
TARGET_DATABASE="${TARGET_DATABASE:-profitlens}"
AGE_IDENTITY="${AGE_IDENTITY:-}"

if [[ "${2:-}" != "--confirm" ]]; then
  echo "Usage: $0 <backup.sql.gz.age> --confirm" >&2
  echo "Set AGE_IDENTITY and TARGET_DATABASE. Restore overwrites data in TARGET_DATABASE." >&2
  exit 2
fi
if [[ -z "$BACKUP_FILE" || ! -f "$BACKUP_FILE" ]]; then
  echo "A readable encrypted backup file is required." >&2
  exit 2
fi
if [[ -z "$AGE_IDENTITY" || ! -f "$AGE_IDENTITY" ]]; then
  echo "AGE_IDENTITY must point to the private age identity file." >&2
  exit 2
fi
if [[ ! "$TARGET_DATABASE" =~ ^[A-Za-z0-9_]+$ ]]; then
  echo "TARGET_DATABASE contains unsupported characters." >&2
  exit 2
fi
command -v docker >/dev/null || { echo "docker is required." >&2; exit 2; }
command -v age >/dev/null || { echo "age is required." >&2; exit 2; }
command -v gzip >/dev/null || { echo "gzip is required." >&2; exit 2; }

if [[ -f "$BACKUP_FILE.sha256" ]]; then
  (cd "$(dirname "$BACKUP_FILE")" && sha256sum --check "$(basename "$BACKUP_FILE").sha256")
else
  echo "Checksum sidecar missing; refusing restore." >&2
  exit 2
fi

docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" exec -T mysql sh -ec \
  'exec mysql --user=root --password="$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS \`$1\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"' sh "$TARGET_DATABASE"

age --decrypt --identity "$AGE_IDENTITY" "$BACKUP_FILE" \
  | gzip -dc \
  | docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" exec -T mysql sh -ec \
      'exec mysql --user=root --password="$MYSQL_ROOT_PASSWORD" "$1"' sh "$TARGET_DATABASE"

echo "Restore stream completed into database: $TARGET_DATABASE"
echo "Run application-specific integrity checks before switching traffic."
