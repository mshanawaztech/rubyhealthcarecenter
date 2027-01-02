# Ruby Health Care Center — Website and Portal

Drupal 11 website (Phase 1) and patient portal (Phase 2) for **Ruby Health Care Center**, an OPD clinic at 2-76/7/A, C. Anjaiah Nagar, Gachibowli, Hyderabad, Telangana 500032.

- **Production:** https://rubyhealthcarecenter.com
- **Staging:** https://staging.rubyhealthcarecenter.com
- **Plan and phases:** see [PLAN.md](PLAN.md)

---

## Tech stack

| Layer | Choice |
|-------|--------|
| CMS / framework | Drupal 11 (Composer-based `drupal/recommended-project`) |
| Language | PHP 8.3 |
| Database | MariaDB / MySQL (Hostinger) |
| Theme | Custom `ruby` theme (Twig + CSS), design from `prototype/index.html` |
| Local dev | DDEV (Docker) |
| CI/CD | GitHub Actions → rsync over SSH → `drush deploy` |
| Hosting | Hostinger Premium web hosting (SSH, Git, PHP, MySQL; no Node.js) |
| Email | Zoho Mail (`accounts@`, `info@`, `appointments@`) |

---

## Phase 2 — Live OPD booking and check-in

**Build order** (agreed 25 Dec 2026; details in [PLAN.md](PLAN.md#51-scope-by-release)):
`v1.0.2` patient confirmation email → `v2.0` reception and live queue → `v2.1` waiting-room monitor → `v2.2` doctor desk → `v2.3` online booking (guest or email-code sign-in) → `v2.4` payments (clinic, Razorpay, Cashfree, PhonePe PG) → `v2.5` patient records → `v2.6` digital orders → `v2.7` Ask Ruby (scripted FAQ) → `v2.8` promotions → `v2.9` telecaller → `v2.10` ABDM.

**Where we are (1 Jan 2027):** production runs tag `v2.20.0`; all 12 additions are live, plus the universal banner, website alerts and the accessibility work. The 12 additions agreed on 1 Jan 2027 ship in these releases:

| Release | Items | Module | Status |
|---------|-------|--------|--------|
| `v2.16.0` | Email reminders, live "your turn" link, Google review request and private feedback (no review gating), referral codes, profit and break-even dashboard, expense log | `ruby_engage`, `ruby_promotions`, `ruby_finance` | ✅ Live |
| `v2.17.0` | BP and sugar tracker with HbA1c recall, children's vaccination card (IAP 2023) with reminders, health check-up packages bookable online | `ruby_care` | ✅ Live |
| `v2.18.0` | Two-step staff login (authenticator app, backup codes) | contrib `tfa` | ✅ Live |
| `v2.19.0` | Telugu, Hindi and Urdu website at `/te`, `/hi`, `/ur` (Urdu right to left) | core language modules + `ruby_site/translations/*.po` | ✅ Live |
| `v2.20.0` | Universal banner and Translate menu, website alerts, one footer, new logo, accessibility (WCAG 2.2 AA) | `ruby_alerts` + Ruby theme | ✅ Live |
| `v2.21.0` | Search visibility in four languages; personal pages kept out of search | `ruby_site` (`Seo`) | ✅ Live |
| `v2.22.0` | Faster first paint, offline emergency page working | Ruby theme, `sw.js` | ✅ Live |
| `v2.23.0` | Website alerts switched on, attendance QR fixed, staff pages accessibility | `ruby_alerts`, `ruby_queue`, `ruby_site` | ✅ Live |
| `v2.24.0` | Verified email and real mobile for online bookings | `ruby_booking` | 🔨 Releasing |

Full list with rules: [PLAN.md §5.1b](PLAN.md#51b-care-and-growth-additions-agreed-1-jan-2027). Prototype: **Care and growth** view.

The patient portal is planned as a clinic operations system rather than a public queue board only:

- Online and walk-in patients share a server-managed live queue.
- Public pages and booking flows include Pediatric OPD and General Medicine services under the clinic's verified pediatric/general-medicine physician.
- Campaign copy may highlight 15+ years of clinical experience, but only after qualifications, active registration and board certification are verified.
- The initial configurable booking limit is 10 patients per doctor-hour; reception/admin can adjust limits by doctor and time period.
- Reception can register walk-ins and squeeze them into the queue after existing waiting patients, with every override audited.
- Check-in supports manual name/phone entry and camera-backed identity matching for Aadhaar, DL, Voter ID, PAN or another valid photo ID. OCR-assisted fields require receptionist confirmation.
- Staff can mark `Booked`, `Arrived`, `Waiting`, `Called`, `With Doctor`, `Completed`, `Held`, `Cancelled`, `No-show` or `Squeeze-in` states.
- The clinic monitor is read-only and displays only a token and first name plus surname/initial; it does not expose phone, diagnosis, vitals or full identity numbers.
- Queue changes update immediately using live server events or the MVP's short-poll fallback.
- Role permissions, consent, audit history, masked identity references and private patient records are mandatory before real patient data is used.
- Patients can book as a guest (name + mobile) or sign in with a one-time code sent by email; SMS/WhatsApp codes follow DLT registration.
- Payments go through one gateway-neutral layer: cash/UPI recorded at the desk, plus Razorpay, Cashfree and PhonePe PG adapters switched on as each KYC completes.

See [docs/QUEUE_AND_CHECKIN.md](docs/QUEUE_AND_CHECKIN.md) for the initial queue, monitor and identity-verification design.

### Interactive prototype

Open `prototype/index.html` directly, or serve the repository root locally:

```bash
python3 -m http.server 8080
```

Then visit `http://localhost:8080/prototype/`. The prototype includes public website, patient booking, reception check-in, walk-in squeeze-in, ID-assisted matching, doctor desk, telecaller and admin views, plus a full-screen waiting-room monitor, and a **Care and growth** view (`prototype/index.html#care`) showing the 12 additions agreed on 1 Jan 2027.

---

## Repository structure

```
rubyhealthcarecenter/
├── .ddev/                     # DDEV local environment config
├── .github/
│   └── workflows/
│       ├── ci.yml             # Lint + checks on every PR
│       └── deploy.yml         # Build and deploy: develop → staging, tags on main → production
├── config/
│   └── sync/                  # Exported Drupal configuration (drush cex)
├── docs/                      # Extra docs: runbooks, decisions, content guides
├── prototype/
│   └── index.html             # Clickable prototype (reference design, sample data)
├── scripts/
│   ├── deploy-remote.sh       # Runs on the server after files are synced
│   └── backup-db.sh           # Nightly DB dump (cron)
├── web/                       # Drupal docroot (served as public_html)
│   ├── modules/custom/        # ruby_* custom modules (Phase 2)
│   ├── themes/custom/ruby/    # Custom theme
│   └── sites/default/
│       ├── settings.php       # Committed; includes settings.local.php
│       └── settings.local.php # NOT committed; per-environment secrets
├── private/                   # NOT committed; private files (outside docroot)
├── composer.json
├── composer.lock
├── README.md
└── PLAN.md
```

---

## Local development

### Prerequisites
- Git, Docker Desktop (or OrbStack), and [DDEV](https://ddev.readthedocs.io/)
- A GitHub account with access to this repo

### First-time setup

```bash
git clone git@github.com:mshanawaztech/rubyhealthcarecenter.git
cd rubyhealthcarecenter
git checkout main

ddev config --project-type=drupal11 --docroot=web --project-name=ruby --php-version=8.3
ddev start
ddev composer install

# Fresh install from the exported config:
ddev drush site:install --existing-config -y --account-name=admin
ddev drush uli            # one-time admin login link
```

The site runs at **https://ruby.ddev.site:8443**.

To work with real-looking content, import a **sanitised** staging dump instead of a fresh install:

```bash
ddev import-db --file=staging-sanitised.sql.gz
ddev drush deploy
```

### Daily workflow

```bash
git checkout main && git pull
git checkout -b feature/doctor-profiles

# ...make changes in the Drupal UI and/or code...

ddev drush cex -y          # export config changes to config/sync
git add -A
git commit -m "feat: doctor profile content type and page"
git push -u origin feature/doctor-profiles
# open a PR into main; merging it deploys staging
```

### Useful commands

| Task | Command |
|------|---------|
| Clear caches | `ddev drush cr` |
| Export config | `ddev drush cex -y` |
| Import config | `ddev drush cim -y` |
| Run updates + import + cache clear | `ddev drush deploy` |
| Add a module | `ddev composer require drupal/<module>` then `ddev drush en <module> -y` |
| Admin login link | `ddev drush uli` |
| Database shell | `ddev mysql` |
| Coding standards | `ddev exec vendor/bin/phpcs --standard=Drupal,DrupalPractice web/modules/custom web/themes/custom` |

---

## Branching model

| Branch | Purpose | Deploys to |
|--------|---------|-----------|
| `main` | Integration; every merge is tested on staging | Staging (on merge) |
| tag `v*` on `main` | A release | Production (on tag) |
| `feature/<name>`, `chore/<name>` | New work, branched from `main`, merged by PR | — |

Since Dec 2026 there is no `develop` branch: `main` plays that role and version tags are the production releases.

- **Versions:** `1.x` website · `2.x` portal · `3.x` app (semantic versioning)
- **Commits:** Conventional Commits (`feat:`, `fix:`, `docs:`, `chore:`, `config:`)
- **PRs:** describe the change, add screenshots for UI, include `config/sync` changes, and CI must pass
- **Never commit:** `settings.local.php`, `.env`, database dumps, SSH keys, `private/`, `web/sites/*/files/`

Release steps:

1. Build, test (`phpunit` kernel tests and `phpcs`), commit and push the feature branch.
2. Merge the pull request when CI is green. That deploys staging; check it there.
3. Tag only after the merge is on `main`, guarded so it refuses otherwise:

```bash
git checkout main && git pull \
&& git log -1 --format=%s | grep -q "<words from the merged commit>" \
&& git tag v2.17.0 && git push origin v2.17.0      # triggers production deploy
```

---

## Pick up on another computer

Everything needed to continue is in this repo: code, exported config (`config/sync`), [PLAN.md](PLAN.md) (what is done and what is next), the prototype and `docs/`. Secrets are not in Git and are not needed to keep building locally.

```bash
git clone git@github.com:mshanawaztech/rubyhealthcarecenter.git   # first time only
cd rubyhealthcarecenter && git fetch --all && git branch -a          # see all work branches
git checkout main                                                   # or the branch PLAN.md §14 names
mkdir -p keys && chmod 700 keys && { [ -f keys/tfa.key ] || (head -c 32 /dev/urandom | base64 > keys/tfa.key); } && chmod 600 keys/tfa.key   # local two-step login key, never in git
ddev start && ddev composer install && ddev drush site:install --existing-config -y --account-name=admin
ddev drush uli
```

- New Mac: follow [docs/MAC_SETUP.md](docs/MAC_SETUP.md) first (DDEV, Git, SSH key for GitHub).
- Where to pick up: [PLAN.md §14](PLAN.md#14-where-to-pick-up-next).
- Never copy the production database to a laptop; local data is test data only.
- Push your branch before you leave one computer, so the other one can pull it.

---

## Hosting setup (one time, Hostinger hPanel)

Do this once for **production** and once for **staging** (as a subdomain `staging.rubyhealthcarecenter.com`).

1. **PHP version:** hPanel → Websites → Advanced → PHP Configuration → set **PHP 8.3**. Enable `gd`, `intl`, `mbstring`, `pdo_mysql`, `opcache`, `zip`. Set `memory_limit` to at least 256M.
2. **Database:** hPanel → Databases → Management → create a database and user, and note the name, user, password and host.
3. **SSH:** hPanel → Advanced → SSH Access → enable SSH and note the host, port (Hostinger usually uses a non-standard port) and username.
4. **Deploy key:** generate a key pair for GitHub Actions only:
   ```bash
   ssh-keygen -t ed25519 -C "github-actions-ruby" -f ruby_deploy_key -N ""
   ```
   Add `ruby_deploy_key.pub` in hPanel → SSH Access → SSH keys. The private key goes into GitHub secrets (below) and nowhere else.
5. **Folder layout on the server:**
   ```
   ~/domains/rubyhealthcarecenter.com/
   ├── app/                 # the synced repo build (composer.json, vendor/, web/, config/)
   ├── private/             # private files (outside web root)
   ├── backups/             # DB dumps
   └── public_html -> app/web   # symlink: the domain serves Drupal's docroot
   ```
   Create the symlink once over SSH (move any default `public_html` content aside first):
   ```bash
   cd ~/domains/rubyhealthcarecenter.com
   mv public_html public_html.bak
   mkdir -p app/web private backups
   ln -s app/web public_html
   ```
6. **settings.local.php:** create `app/web/sites/default/settings.local.php` on the server (never in Git) with the database credentials, hash salt, trusted host patterns, and the private file path:
   ```php
   <?php
   $databases['default']['default'] = [
     'driver' => 'mysql', 'host' => 'localhost', 'port' => '3306',
     'database' => 'DB_NAME', 'username' => 'DB_USER', 'password' => 'DB_PASS',
     'prefix' => '', 'collation' => 'utf8mb4_general_ci',
   ];
   $settings['hash_salt'] = 'LONG_RANDOM_STRING';
   $settings['trusted_host_patterns'] = ['^rubyhealthcarecenter\.com$', '^www\.rubyhealthcarecenter\.com$'];
   $settings['file_private_path'] = '/home/USER/domains/rubyhealthcarecenter.com/private';
   $settings['config_sync_directory'] = '../config/sync';
   ```
7. **Files directory:** `app/web/sites/default/files` must be writable, and it's never overwritten by deploys (it's excluded from rsync).
8. **SSL:** hPanel → Security → SSL → install the free SSL certificate and force HTTPS.
9. **Cron:** hPanel → Advanced → Cron Jobs → every hour:
   ```
   cd ~/domains/rubyhealthcarecenter.com/app && vendor/bin/drush cron
   ```

---

## Deployment (CI/CD)

### How it works

1. A merge into `main` deploys to **staging**. Pushing a tag `v*` deploys to **production**. The Actions tab also has a **Run workflow** button for either. First-time server setup: [docs/STAGING.md](docs/STAGING.md) and [docs/PRODUCTION.md](docs/PRODUCTION.md).
2. GitHub Actions checks out the code, runs `composer install --no-dev --optimize-autoloader`, and builds the theme assets if any.
3. The build is rsynced over SSH to `~/rhc-staging/app` or `~/rhc-prod/app`, excluding `web/sites/default/files`, `settings.local.php` and `private/`. Staging's subdomain folder is a symlink to `web/`; production links each item of `web/` into `public_html`.
4. `scripts/deploy-remote.sh` runs on the server: maintenance mode on, `drush deploy` (database updates, config import, cache rebuild), maintenance mode off.

Composer runs on GitHub's machines, not on the shared host, which avoids memory limits on Hostinger.

### GitHub secrets (Settings → Secrets and variables → Actions)

| Secret | Example / where to get it |
|--------|---------------------------|
| `SSH_HOST` | hPanel → SSH Access |
| `SSH_PORT` | hPanel → SSH Access |
| `SSH_USER` | hPanel → SSH Access |
| `SSH_PRIVATE_KEY` | contents of `ruby_deploy_key` |
| `PROD_PATH` | `/home/u180152952/rhc-prod/app` (production environment) |
| `STAGING_PATH` | `/home/u180152952/rhc-staging/app` (staging environment) |

Secrets live in GitHub **Environments** (`staging`, `production`). Environment variables: `SSH_KNOWN_HOSTS` (pinned server key, both), `PUBLIC_HTML` (production), optional `PHP_BIN`.

### Sketch of `.github/workflows/deploy.yml`

```yaml
name: Deploy
on:
  push:
    branches: [main]
    tags: ['v*']
jobs:
  deploy:
    runs-on: ubuntu-latest
    environment: ${{ startsWith(github.ref, 'refs/tags/') && 'production' || 'staging' }}
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '8.3', tools: composer }
      - run: composer install --no-dev --optimize-autoloader --no-interaction
      - name: Set up SSH
        run: |
          mkdir -p ~/.ssh
          echo "${{ secrets.SSH_PRIVATE_KEY }}" > ~/.ssh/id_ed25519
          chmod 600 ~/.ssh/id_ed25519
          ssh-keyscan -p ${{ secrets.SSH_PORT }} ${{ secrets.SSH_HOST }} >> ~/.ssh/known_hosts
      - name: Sync files
        env:
          TARGET: ${{ startsWith(github.ref, 'refs/tags/') && secrets.PROD_PATH || secrets.STAGING_PATH }}
        run: |
          rsync -az --delete \
            --exclude '.git' --exclude '.ddev' --exclude 'private/' \
            --exclude 'web/sites/default/files/' --exclude 'web/sites/default/settings.local.php' \
            -e "ssh -p ${{ secrets.SSH_PORT }}" ./ ${{ secrets.SSH_USER }}@${{ secrets.SSH_HOST }}:$TARGET/
      - name: Run Drupal deploy
        env:
          TARGET: ${{ startsWith(github.ref, 'refs/tags/') && secrets.PROD_PATH || secrets.STAGING_PATH }}
        run: ssh -p ${{ secrets.SSH_PORT }} ${{ secrets.SSH_USER }}@${{ secrets.SSH_HOST }} "cd $TARGET && bash scripts/deploy-remote.sh"
```

### `scripts/deploy-remote.sh`

```bash
#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
vendor/bin/drush state:set system.maintenance_mode 1 --input-format=integer
vendor/bin/drush deploy -y
vendor/bin/drush state:set system.maintenance_mode 0 --input-format=integer
vendor/bin/drush cr
```

### Rollback

1. Redeploy the previous tag: re-run the **Deploy** workflow for the earlier `v*` tag from the Actions tab.
2. If a database change caused the problem, restore the latest backup from `~/rhc-prod/backups/` (or from hPanel backups); see [docs/PRODUCTION.md](docs/PRODUCTION.md#restore-a-backup).

---

## Backups

- **Hostinger:** automatic backups included in the plan (hPanel → Files → Backups).
- **Our own:** a nightly hPanel cron runs `scripts/backup-remote.sh` (database dump + uploaded and private files, 14 days in `~/rhc-prod/backups/`). Download a copy off the server weekly. Drupal cron runs hourly through `scripts/cron-remote.sh`.
- **Before every production release:** take a manual DB dump.
- **Test a restore** on staging once a month.

---

## Security checklist

- [ ] Admin accounts use strong passwords and two-factor authentication (TFA module)
- [x] `trusted_host_patterns` set; `settings.local.php` permissions `444`
- [x] Security headers and a strict Content-Security-Policy on public pages; version files and the web installer blocked
- [ ] Drupal core and contrib security updates applied within a week of release
- [ ] Private file system for prescriptions and lab reports (Phase 2)
- [x] Staging is password-protected (Shield) and uses no real patient data
- [ ] Only the GitHub deploy key and named admins have SSH access
- [x] Forms protected from spam (Honeypot, per-user and total rate limits)
- [ ] Queue monitor exposes only token and display name, never phone or identity numbers
- [ ] Identity images are not retained unless explicitly approved and consented; stored ID references are masked
- [ ] Squeeze-in and manual queue overrides require a named staff account and audit entry
- [ ] Reception and doctor sessions expire automatically and real patient data never enters staging
---

## Contacts and access

| What | Where |
|------|-------|
| Hosting, domain, DNS | Hostinger hPanel (hpanel.hostinger.com) |
| Email admin | Zoho Mail admin console (mailadmin.zoho.com) |
| Code | GitHub `mshanawaztech/rubyhealthcarecenter` |
| General email | info@rubyhealthcarecenter.com |

Note: don't change the MX, SPF (`v=spf1 include:zohomail.com ~all`), DKIM (`zmail._domainkey`) or `_dmarc` DNS records in Hostinger without checking email still works afterwards.
