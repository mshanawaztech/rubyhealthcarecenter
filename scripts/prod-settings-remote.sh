#!/usr/bin/env bash
# Writes settings.local.php for PRODUCTION on the Hostinger server. Run it ON the
# server once, before the first install:
#   bash scripts/prod-settings-remote.sh
# Passwords are typed with hidden input, so they never appear in chat, git or
# shell history. Re-run with FORCE=1 to rewrite the file (e.g. a new password).
set -euo pipefail
cd "$(dirname "$0")/.."
BASE="$(cd .. && pwd)"
OUT=web/sites/default/settings.local.php
if [ -f "$OUT" ] && [ "${FORCE:-0}" != 1 ]; then
  echo "$OUT already exists. Run with FORCE=1 to replace it." >&2; exit 1
fi
mkdir -p "$BASE/private" "$BASE/tmp" "$BASE/backups"
chmod 700 "$BASE/private" "$BASE/tmp" "$BASE/backups"

read -rsp "Production database password (u180152952_rhc_prod): " DBPW; echo
read -rp  "Zoho mailbox that sends the emails [info@rubyhealthcarecenter.com]: " SMTP_USER
SMTP_USER="${SMTP_USER:-info@rubyhealthcarecenter.com}"
read -rp  "Zoho SMTP host [smtp.zoho.in]: " SMTP_HOST
SMTP_HOST="${SMTP_HOST:-smtp.zoho.in}"
read -rsp "Zoho APP password for $SMTP_USER (not the login password): " SMTP_PASS; echo
[ -n "$DBPW" ] && [ -n "$SMTP_PASS" ] || { echo "Both passwords are needed. Nothing done." >&2; exit 1; }
SALT=$(openssl rand -hex 48)

[ -f "$OUT" ] && chmod u+w "$OUT"
cat > "$OUT" <<'PHP'
<?php

// PRODUCTION settings. Not in git. Keep this file read-only (chmod 444).

// One address for the site: www goes to the bare domain. (HTTP -> HTTPS is
// handled by hPanel's "Force HTTPS", which sees the real visitor protocol.)
if (PHP_SAPI !== 'cli' && strtolower($_SERVER['HTTP_HOST'] ?? '') === 'www.rubyhealthcarecenter.com') {
  header('Location: https://rubyhealthcarecenter.com' . ($_SERVER['REQUEST_URI'] ?? '/'), TRUE, 301);
  exit;
}

$databases['default']['default'] = [
  'database' => 'u180152952_rhc_prod',
  'username' => 'u180152952_rhc_prod',
  'password' => __DBPW__,
  'host' => 'localhost',
  'port' => '3306',
  'driver' => 'mysql',
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
];

$settings['hash_salt'] = '__SALT__';
$settings['trusted_host_patterns'] = [
  '^rubyhealthcarecenter\.com$',
  '^www\.rubyhealthcarecenter\.com$',
];
$settings['config_sync_directory'] = '../config/sync';
$settings['file_private_path'] = '__BASE__/private';
$settings['file_temp_path'] = '__BASE__/tmp';
$config['system.logging']['error_level'] = 'hide';

// Cron runs from hPanel (scripts/cron-remote.sh), not on page visits.
$config['automated_cron.settings']['interval'] = 0;
$config['simple_sitemap.settings']['base_url'] = 'https://rubyhealthcarecenter.com';

// Outgoing mail through Zoho. The site's From address must be this mailbox
// (or one of its aliases), or Zoho refuses to send.
$config['system.site']['mail'] = __SMTP_USER__;
$config['system.mail']['mailer_dsn'] = [
  'scheme' => 'smtps',
  'host' => __SMTP_HOST__,
  'port' => 465,
  'user' => __SMTP_USER__,
  'password' => __SMTP_PASS__,
  'options' => [],
];
PHP

DBPW="$DBPW" SMTP_USER="$SMTP_USER" SMTP_HOST="$SMTP_HOST" SMTP_PASS="$SMTP_PASS" php -r '
$f = $argv[1]; $c = file_get_contents($f);
foreach (["DBPW", "SMTP_USER", "SMTP_HOST", "SMTP_PASS"] as $k) {
  $c = str_replace("__{$k}__", var_export(getenv($k), true), $c);
}
file_put_contents($f, $c);' "$OUT"
sed -i "s|__SALT__|$SALT|; s|__BASE__|$BASE|g" "$OUT"
unset DBPW SMTP_PASS
chmod 444 "$OUT"
php -l "$OUT"
echo "Wrote $OUT"
