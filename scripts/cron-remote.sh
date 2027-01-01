#!/usr/bin/env bash
# Drupal cron for a Hostinger server. Add in hPanel -> Advanced -> Cron Jobs,
# every hour:   bash /home/USER/rhc-prod/app/scripts/cron-remote.sh
set -euo pipefail
cd "$(dirname "$0")/.."
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
# Links in emails sent by cron (reminders, feedback) need the site address.
case "$(pwd)" in
  *rhc-staging*) URI="${SITE_URI:-https://staging.rubyhealthcarecenter.com}" ;;
  *) URI="${SITE_URI:-https://rubyhealthcarecenter.com}" ;;
esac
"${PHP_BIN:-php}" vendor/drush/drush/drush.php cron --quiet --uri="$URI"
