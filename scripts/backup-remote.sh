#!/usr/bin/env bash
# Nightly backup for a Hostinger server: database dump + uploaded files, kept
# for 14 days in ../backups (outside the web root, readable only by the owner).
# Add in hPanel -> Advanced -> Cron Jobs, once a day:
#   bash /home/USER/rhc-prod/app/scripts/backup-remote.sh
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
DEST="$(cd .. && pwd)/backups"
STAMP=$(date +%Y%m%d-%H%M)
mkdir -p "$DEST"
"${PHP_BIN:-php}" vendor/drush/drush/drush.php sql:dump --gzip --structure-tables-key=common \
  --result-file="$DEST/db-$STAMP.sql" --quiet
# Public uploads, plus the private files folder next to the app.
tar -czf "$DEST/files-$STAMP.tar.gz" -C "$(pwd)/web/sites/default" files -C "$(cd .. && pwd)" private
find "$DEST" -maxdepth 1 -type f \( -name 'db-*.sql.gz' -o -name 'files-*.tar.gz' \) -mtime +14 -delete
echo "Backup written: $DEST/db-$STAMP.sql.gz"
# Sundays: an encrypted copy off the server (see offsite-backup-remote.sh).
# A failure here never stops the nightly backup.
if [ "$(date +%u)" = 7 ]; then
  bash scripts/offsite-backup-remote.sh "$DEST/db-$STAMP.sql.gz" "$DEST/files-$STAMP.tar.gz" || echo "Off-server copy skipped." >&2
fi
