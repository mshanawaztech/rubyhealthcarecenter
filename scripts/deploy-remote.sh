#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

vendor/bin/drush state:set system.maintenance_mode 1 --input-format=integer
vendor/bin/drush deploy -y
vendor/bin/drush state:set system.maintenance_mode 0 --input-format=integer
vendor/bin/drush cr
