#!/usr/bin/env bash
# Replaces ONLY the outgoing-mail (SMTP) login in settings.local.php on the
# server, for example after a Zoho password reset. Nothing else in the file
# changes (database password, hash salt and paths stay as they are).
# Run it ON the server from the app folder:
#   bash scripts/smtp-login-remote.sh
# The app password is typed with hidden input, so it never appears in chat,
# git or shell history.
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=web/sites/default/settings.local.php
[ -f "$OUT" ] || { echo "$OUT not found. Nothing changed." >&2; exit 1; }
export PHP_INI_SCAN_DIR=":$(pwd)/scripts/php-cli"
DRUSH="${PHP_BIN:-php} vendor/drush/drush/drush.php"

CURRENT="$(php -r '$config = []; $databases = []; $settings = []; $app_root = "web"; $site_path = "sites/default"; include $argv[1]; echo $config["system.mail"]["mailer_dsn"]["user"] ?? "";' "$OUT" 2>/dev/null || true)"
CLINIC="$($DRUSH php:eval 'print \Drupal::service("ruby_mail.mailbox")->savedUser();' 2>/dev/null || true)"
echo "Sending login now:          ${CURRENT:-none}"
echo "Login saved in Clinic mail: ${CLINIC:-none}"
SMTP_PASS_B64=""
if [ -n "$CLINIC" ]; then
  read -rp "Use the login saved in Clinic mail ($CLINIC) and its saved password? [Y/n]: " USE_SAVED
  if [ "${USE_SAVED:-Y}" != n ] && [ "${USE_SAVED:-Y}" != N ]; then
    SMTP_USER="$CLINIC"
    # Read the saved password on the server itself; it is never shown.
    SMTP_PASS_B64="$($DRUSH php:eval '$c = \Drupal::service("ruby_mail.mailbox"); $m = new \ReflectionMethod($c, "savedLogin"); $m->setAccessible(TRUE); $l = $m->invoke($c); print $l ? base64_encode($l["password"]) : "";' 2>/dev/null || true)"
    [ -n "$SMTP_PASS_B64" ] || { echo "The Clinic mail password could not be read (it may need saving again in Clinic mail). Nothing changed." >&2; exit 1; }
  fi
fi
if [ -z "$SMTP_PASS_B64" ]; then
  DEFAULT="${CLINIC:-$CURRENT}"
  read -rp "Zoho login mailbox to send with [$DEFAULT]: " SMTP_USER
  SMTP_USER="${SMTP_USER:-$DEFAULT}"
  if ! printf '%s' "$SMTP_USER" | grep -Eq '^[^@[:space:]]+@[^@[:space:]]+\.[a-z]{2,}$'; then
    echo "That is not an email address (a password in the wrong box?). Nothing changed." >&2; exit 1
  fi
  read -rsp "Zoho APP password for $SMTP_USER (not the login password): " SMTP_PASS; echo
  [ -n "$SMTP_PASS" ] || { echo "No password typed. Nothing changed." >&2; exit 1; }
  SMTP_PASS_B64="$(printf '%s' "$SMTP_PASS" | base64 | tr -d '\n')"
  unset SMTP_PASS
fi

cp -p "$OUT" "$OUT.before-smtp-change"
chmod 644 "$OUT"
FIX="$(mktemp)"
cat > "$FIX" <<'PHP'
<?php
$f = $argv[1];
$c = file_get_contents($f);
if (!preg_match('/(\$config\[\x27system\.mail\x27\]\[\x27mailer_dsn\x27\]\s*=\s*\[)(.*?)(\];)/s', $c, $m)) {
  fwrite(STDERR, "Mail settings block not found. Nothing changed.\n");
  exit(1);
}
$quoted = '\x27(?:[^\x27\\\\]|\\\\.)*\x27';
$inner = preg_replace_callback('/(\x27user\x27\s*=>\s*)' . $quoted . '/', fn($x) => $x[1] . var_export(getenv('SMTP_USER'), TRUE), $m[2], 1, $u);
$inner = preg_replace_callback('/(\x27password\x27\s*=>\s*)' . $quoted . '/', fn($x) => $x[1] . var_export(base64_decode((string) getenv('SMTP_PASS_B64'), TRUE), TRUE), $inner, 1, $p);
if ($u !== 1 || $p !== 1) {
  fwrite(STDERR, "Login lines not found. Nothing changed.\n");
  exit(1);
}
file_put_contents($f, str_replace($m[0], $m[1] . $inner . $m[3], $c));
PHP
STATUS=0; SMTP_USER="$SMTP_USER" SMTP_PASS_B64="$SMTP_PASS_B64" php "$FIX" "$OUT" || STATUS=$?; rm -f "$FIX"; [ $STATUS = 0 ] || { cp -p "$OUT.before-smtp-change" "$OUT"; chmod 444 "$OUT"; rm -f "$OUT.before-smtp-change"; exit 1; }
unset SMTP_PASS_B64
chmod 444 "$OUT"
php -l "$OUT" >/dev/null || { echo "The file did not check out; putting the old one back." >&2; chmod 644 "$OUT"; cp -p "$OUT.before-smtp-change" "$OUT"; chmod 444 "$OUT"; exit 1; }
rm -f "$OUT.before-smtp-change"
$DRUSH cr >/dev/null
echo "Sending login updated to $SMTP_USER."
