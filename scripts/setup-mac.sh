#!/usr/bin/env bash
# Sets up the Ruby Health Care Center site locally with DDEV on macOS.
# Safe to re-run: it reinstalls the site from scratch each time.
set -euo pipefail
cd "$(dirname "$0")/.."

LOCAL=web/sites/default/settings.local.php
if [ ! -f "$LOCAL" ]; then
  cp web/sites/default/settings.local.php.example "$LOCAL"
  SALT="$(openssl rand -hex 32)"
  sed -i '' "s/replace-with-a-long-random-string/${SALT}/" "$LOCAL"
  echo "Created $LOCAL"
fi
mkdir -p config/sync private

ddev start
ddev composer install

if ls config/sync/*.yml >/dev/null 2>&1; then
  # Config has been exported before: install exactly from it.
  ddev drush site:install --existing-config -y --account-name=admin
else
  # First run: install the standard profile, enable our modules and theme,
  # then export the result so the next install can use --existing-config.
  ddev drush site:install standard -y --account-name=admin \
    --site-name="Ruby Health Care Center" --site-mail=info@rubyhealthcarecenter.com
  ddev drush pm:enable admin_toolbar honeypot metatag pathauto redirect \
    schema_metatag simple_sitemap webform ruby_site -y
  ddev drush theme:enable ruby -y
  ddev drush config:set system.theme default ruby -y
  ddev drush config:set system.site page.front /home -y
  ddev drush config:set system.date timezone.default Asia/Kolkata -y
  ddev drush config:set system.date country.default IN -y
  ddev drush cex -y
  echo "Exported config to config/sync. Commit it together with composer.lock."
fi

# Starter content (services, opening-day camp). Each hook runs only once.
ddev drush deploy:hook -y
ddev drush cr
echo
echo "Site: $(ddev describe -j | python3 -c 'import json,sys;print(json.load(sys.stdin)["raw"]["primary_url"])')"
echo "One-time admin login:"
ddev drush uli
