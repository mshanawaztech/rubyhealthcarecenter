#!/usr/bin/env bash
# PRODUCTION only. Serves Drupal's web/ folder from Hostinger's public_html.
#
# public_html also holds the staging subdomain's folder, so it can't simply be
# replaced by a link to web/. Instead every top-level item of web/ gets its own
# symlink in public_html, and .htaccess + robots.txt are copied as real files
# (some servers ignore a symlinked .htaccess). Runs on every production deploy
# (see deploy-remote.sh), so items added by Drupal updates are picked up.
#   bash scripts/link-docroot-remote.sh /home/USER/domains/example.com/public_html
set -euo pipefail
cd "$(dirname "$0")/.."
WEB="$(pwd)/web"
DOCROOT="${1:?Usage: link-docroot-remote.sh /path/to/public_html}"
[ -d "$DOCROOT" ] || { echo "$DOCROOT not found." >&2; exit 1; }
[ -f "$WEB/index.php" ] || { echo "$WEB/index.php not found: sync the code first." >&2; exit 1; }

for src in "$WEB"/* "$WEB"/.[!.]*; do
  [ -e "$src" ] || continue
  name="$(basename "$src")"
  case "$name" in
    # Copied below, or not needed on a live site.
    .htaccess|robots.txt|.DS_Store|.gitignore|example.gitignore|.csslintrc|.eslintignore|.eslintrc.json|.ht.router.php|INSTALL.txt|README.md) continue ;;
  esac
  dest="$DOCROOT/$name"
  if [ -L "$dest" ]; then
    [ "$(readlink "$dest")" = "$src" ] || ln -sfn "$src" "$dest"
  elif [ -e "$dest" ]; then
    echo "Skipped $dest: a real file or folder is in the way." >&2
  else
    ln -s "$src" "$dest"
  fi
done
cp -f "$WEB/.htaccess" "$DOCROOT/.htaccess"
cp -f "$WEB/robots.txt" "$DOCROOT/robots.txt"

# Hostinger's "Coming soon" page (default.php) would be served instead of
# index.php. Keep it outside the web root.
if [ -f "$DOCROOT/default.php" ]; then
  mkdir -p "$(pwd)/../backups"
  mv "$DOCROOT/default.php" "$(pwd)/../backups/hostinger-default.php"
fi
echo "public_html now serves $WEB"
