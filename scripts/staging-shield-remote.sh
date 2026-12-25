#!/usr/bin/env bash
# Turns on the browser password (Shield) for STAGING. Run once on the server:
#   bash scripts/staging-shield-remote.sh
# Asks for the user name and password with hidden input, so they never appear
# in chat, git or shell history. Running it again replaces the old credentials.
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=web/sites/default/settings.local.php
[ -f "$OUT" ] || { echo "$OUT not found." >&2; exit 1; }
read -rp  "Staging user name: " SH_USER
read -rsp "Staging password: " SH_PASS; echo
[ -n "$SH_USER" ] && [ -n "$SH_PASS" ] || { echo "Both are needed. Nothing done." >&2; exit 1; }
chmod u+w "$OUT"
# Drop an earlier Shield block, then append a fresh one.
sed -i '/^\/\/ BEGIN staging shield$/,/^\/\/ END staging shield$/d' "$OUT"
SH_USER="$SH_USER" SH_PASS="$SH_PASS" php -r '
$u = var_export(getenv("SH_USER"), true); $p = var_export(getenv("SH_PASS"), true);
file_put_contents($argv[1], "\n// BEGIN staging shield\n"
  . "\$config[\"shield.settings\"][\"shield_enable\"] = TRUE;\n"
  . "\$config[\"shield.settings\"][\"credentials\"][\"shield\"][\"user\"] = $u;\n"
  . "\$config[\"shield.settings\"][\"credentials\"][\"shield\"][\"pass\"] = $p;\n"
  . "\$config[\"shield.settings\"][\"print\"] = \"Ruby Health Care Center staging\";\n"
  . "// END staging shield\n", FILE_APPEND);' "$OUT"
unset SH_USER SH_PASS
chmod 444 "$OUT"
php -l "$OUT"
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
php vendor/drush/drush/drush.php cr
echo "Shield credentials set. It switches on once the shield module is enabled by a deploy."
