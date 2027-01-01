#!/usr/bin/env bash
# Weekly off-server copy: encrypts the newest backup with the PUBLIC key in
# ../private/backup-public.pem and emails it to the clinic's Zoho mailbox.
# Only the private key, kept on the owner's Mac, can open it: the server and
# the mailbox hold nothing readable. backup-remote.sh runs this on Sundays.
#   bash scripts/offsite-backup-remote.sh [db.sql.gz] [files.tar.gz]
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
DRUSH="${PHP_BIN:-php} vendor/drush/drush/drush.php"
BASE="$(cd .. && pwd)"
KEY="$BASE/private/backup-public.pem"
LIMIT=$((20 * 1024 * 1024))
[ -f "$KEY" ] || { echo "No backup key at $KEY: off-server copy skipped." >&2; exit 1; }
DB="${1:-$(ls -t "$BASE"/backups/db-*.sql.gz 2>/dev/null | head -1)}"
FILES="${2:-$(ls -t "$BASE"/backups/files-*.tar.gz 2>/dev/null | head -1)}"
[ -n "$DB" ] && [ -f "$DB" ] || { echo "No database backup found: off-server copy skipped." >&2; exit 1; }
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
STAMP="$(date +%Y-%m-%d)"
# Database always; uploaded files too while the total stays under the limit.
IN="$WORK/ruby-backup-$STAMP.tar"
tar -cf "$IN" -C "$(dirname "$DB")" "$(basename "$DB")"
NOTE="database"
if [ -n "$FILES" ] && [ -f "$FILES" ] && [ $(( $(stat -c %s "$DB") + $(stat -c %s "$FILES") )) -lt $LIMIT ]; then
  tar -rf "$IN" -C "$(dirname "$FILES")" "$(basename "$FILES")"
  NOTE="database and uploaded files"
fi
OUT="$IN.enc"
"${PHP_BIN:-php}" -r '
$ok = openssl_pkcs7_encrypt($argv[1], $argv[2], file_get_contents($argv[3]), [], PKCS7_BINARY, OPENSSL_CIPHER_AES_256_CBC);
exit($ok ? 0 : 1);' "$IN" "$OUT" "$KEY" || { echo "Encryption failed: nothing sent." >&2; exit 1; }
if [ "$(stat -c %s "$OUT")" -gt $((25 * 1024 * 1024)) ]; then
  echo "Encrypted backup is over 25 MB, too big to email. Nothing sent; download it from ../backups instead." >&2
  NOTE="TOO BIG"
fi
cat > "$WORK/send.php" <<'PHP'
<?php
$mail = \Drupal::service('ruby_mail.mailbox');
$to = $mail->savedUser();
if ($to === '') {
  fwrite(STDERR, "No Clinic mail login saved: nothing sent.\n");
  exit(1);
}
$note = getenv('NOTE');
$file = getenv('OUT');
$big = $note === 'TOO BIG';
$mail->send([
  'from' => $mail->fromAddress(),
  'to' => [$to],
  'subject' => 'Weekly encrypted backup ' . getenv('STAMP') . ($big ? ' - NOT ATTACHED (too big)' : ''),
  'body' => $big
    ? 'This week the encrypted backup was over 25 MB, so it is not attached. It stays on the server in the backups folder.'
    : 'Attached: the encrypted weekly backup (' . $note . ') of rubyhealthcarecenter.com. Only the private key kept on the owner\'s Mac can open it (see the runbook: openssl smime -decrypt). Keep this email; older ones can be deleted after a few months.',
  'attachments' => $big ? [] : [[
    'filename' => basename($file),
    'type' => 'application/octet-stream',
    'contents' => file_get_contents($file),
  ],
  ],
]);
print "Off-server backup emailed to the Clinic mail mailbox.\n";
PHP
OUT="$OUT" NOTE="$NOTE" STAMP="$STAMP" $DRUSH php:script "$WORK/send.php"
