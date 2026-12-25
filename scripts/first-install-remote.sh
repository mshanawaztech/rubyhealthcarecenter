#!/usr/bin/env bash
# One-time install of the site on a new server (staging or production), from the
# exported configuration. Run over SSH from the app folder after the first deploy
# has synced the files:   bash scripts/first-install-remote.sh
# It refuses to run if Drupal is already installed, so it can't wipe a live site.
set -euo pipefail
cd "$(dirname "$0")/.."

PHP_BIN="${PHP_BIN:-php}"
# Shared hosts (Hostinger) disable proc_open, which Drush needs for its
# sub-commands. Load scripts/php-cli/*.ini for CLI PHP only; the leading ":"
# keeps the host's own ini files. Sub-processes inherit this variable.
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
# vendor/bin/drush is a bash wrapper in Drush 13, so call the PHP entry point
# directly; otherwise PHP_BIN would just print the wrapper and "succeed".
drush() { "$PHP_BIN" vendor/drush/drush/drush.php "$@"; }

if drush status --field=bootstrap 2>/dev/null | grep -q Successful; then
  echo "Drupal is already installed here. Nothing done." >&2
  exit 1
fi
[ -f web/sites/default/settings.local.php ] || { echo "Create web/sites/default/settings.local.php first (see README)." >&2; exit 1; }

drush site:install --existing-config -y --account-name=admin --account-mail=accounts@rubyhealthcarecenter.com
drush deploy:hook -y
drush cr
echo
echo "Installed. One-time admin login link (open it, then set a strong password):"
drush uli --uri="${SITE_URI:-https://staging.rubyhealthcarecenter.com}"
