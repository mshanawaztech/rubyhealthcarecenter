#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

ddev start
ddev composer install
ddev drush site:install --existing-config -y --account-name=admin
ddev drush pm:enable admin_toolbar honeypot metatag pathauto redirect schema_metatag simple_sitemap webform ruby_site -y
ddev drush theme:enable ruby -y
ddev drush config:set system.theme default ruby -y
ddev drush config:set system.site page.front /home -y
ddev drush cr
ddev drush uli
