# macOS setup

This repository is designed for macOS with DDEV already installed.

```bash
git clone git@github.com:mshanawaztech/rubyhealthcarecenter.git
cd rubyhealthcarecenter
git switch develop
ddev start
ddev composer install
ddev drush site:install --existing-config -y --account-name=admin
ddev drush uli
```

Open the site URL reported by DDEV, normally `https://ruby.ddev.site:8443`.

Alternatively, after Docker Desktop is running, execute:

```bash
bash scripts/setup-mac.sh
```

Before generating the first site configuration, copy the local settings example:

```bash
cp web/sites/default/settings.local.php.example web/sites/default/settings.local.php
```

Do not commit `web/sites/default/settings.local.php`.

Useful commands:

```bash
ddev drush cex -y
ddev drush cim -y
ddev drush deploy
ddev drush cr
ddev exec vendor/bin/phpcs --standard=Drupal,DrupalPractice web/modules/custom web/themes/custom
```
