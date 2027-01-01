#!/usr/bin/env bash
# Runs on the server after GitHub Actions has synced the files.
# PHP_BIN lets the host's PHP 8.3 binary be used when `php` is an older version,
# for example PHP_BIN=/opt/alt/php83/usr/bin/php on CloudLinux hosts.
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

"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' \
  || { echo "PHP 8.3+ needed, found $("$PHP_BIN" -r 'echo PHP_VERSION;'). Set PHP_BIN." >&2; exit 1; }

if ! drush status --field=bootstrap 2>/dev/null | grep -q Successful; then
  echo "Drupal is not installed here yet. Run scripts/first-install-remote.sh once over SSH." >&2
  exit 1
fi

# Production only: serve web/ from public_html (PUBLIC_HTML is set by the
# workflow for version tags; staging uses a folder symlink instead). Done only
# once Drupal is installed, so the public never sees the web installer.
if [ -n "${PUBLIC_HTML:-}" ]; then
  bash scripts/link-docroot-remote.sh "$PUBLIC_HTML"
fi
drush state:set system.maintenance_mode 1 --input-format=integer
# If the deploy fails, the site stays in maintenance mode on purpose: a half-applied
# update is worse than a short outage. Fix the problem, then redeploy.
drush deploy -y
# Telugu, Hindi and Urdu page text: the .po files in git are the source of
# truth, so each deploy loads them again (edits made in the site UI are
# overwritten on purpose).
if drush pm:list --status=enabled --type=module --field=name 2>/dev/null | grep -qx locale; then
  for po in web/modules/custom/ruby_site/translations/*.po; do
    drush locale:import "$(basename "$po" .po)" "$po" --type=customized --override=all
  done
fi
drush state:set system.maintenance_mode 0 --input-format=integer
drush cr
echo "Deploy finished."
