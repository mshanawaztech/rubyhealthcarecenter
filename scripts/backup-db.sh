#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
BACKUP_DIR="${BACKUP_DIR:-../backups}"
mkdir -p "$BACKUP_DIR"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
vendor/bin/drush sql-dump --gzip --result-file="${BACKUP_DIR}/ruby-${STAMP}.sql"
find "$BACKUP_DIR" -name 'ruby-*.sql.gz' -mtime +14 -delete
