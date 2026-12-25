# Production (rubyhealthcarecenter.com)

Production runs on the same Hostinger account as staging. A **version tag**
(`v1.0.0`, `v1.0.1`, …) deploys it; merges into `main` deploy staging only.

| What | Where |
|---|---|
| Drupal app | `/home/u180152952/rhc-prod/app` |
| Private files, temp, backups | `/home/u180152952/rhc-prod/{private,tmp,backups}` |
| Web root | `public_html` holds one symlink per item of `app/web` (made by `scripts/link-docroot-remote.sh` on every production deploy). The `staging` folder link sits beside them and is never touched. |
| Database | `u180152952_rhc_prod` |
| Settings | `app/web/sites/default/settings.local.php` (not in git, read-only), written by `scripts/prod-settings-remote.sh` |

## GitHub environment `production`

Secrets: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `PROD_PATH`
(`/home/u180152952/rhc-prod/app`).
Variables: `PUBLIC_HTML` (`/home/u180152952/domains/rubyhealthcarecenter.com/public_html`),
`SSH_KNOWN_HOSTS` (pinned host key), optional `PHP_BIN`.

## First go-live (once)

1. Create the database `u180152952_rhc_prod` in hPanel.
2. `mkdir -p ~/rhc-prod/app` on the server.
3. Tag `v1.0.0` and push it. The deploy syncs the code and stops at
   "Drupal is not installed here yet" — expected. The public still sees
   Hostinger's "Coming soon" page.
4. On the server: `bash ~/rhc-prod/app/scripts/prod-settings-remote.sh`
   (asks for the DB password and the Zoho **app** password, hidden).
5. On the server: `cd ~/rhc-prod/app && ADMIN_NAME=<your-name> SITE_URI=https://rubyhealthcarecenter.com bash scripts/first-install-remote.sh`
6. Re-run the `v1.0.0` deploy. It links `public_html` and the site is live.
7. hPanel → Security → SSL: **Force HTTPS** on.
8. hPanel → Advanced → Cron Jobs:
   - hourly: `bash /home/u180152952/rhc-prod/app/scripts/cron-remote.sh`
   - daily (e.g. 02:30): `bash /home/u180152952/rhc-prod/app/scripts/backup-remote.sh`

## Every release after that

```bash
git checkout main && git pull
git tag -a v1.0.1 -m "What changed"
git push origin v1.0.1
```

After a release that removes or blocks files, flush the CDN:
hPanel → Performance → CDN → **Flush cache** (rubyhealthcarecenter.com).

## Restore a backup

Backups are in `~/rhc-prod/backups` (14 days): `db-*.sql.gz` and `files-*.tar.gz`.

```bash
cd ~/rhc-prod/app && export PHP_INI_SCAN_DIR=":$PWD/scripts/php-cli"
gunzip -c ../backups/db-YYYYMMDD-HHMM.sql.gz | php vendor/drush/drush/drush.php sql:cli
php vendor/drush/drush/drush.php cr
```

## Rules

- Never copy the production database to staging or a laptop: it holds patients' call-back requests.
- Passwords and keys go only into the hidden prompts, GitHub secrets or a password manager — never into chat, git or email.
