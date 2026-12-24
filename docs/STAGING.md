# Staging setup (one time)

Staging is `https://staging.rubyhealthcarecenter.com`. It runs the latest `main`, uses test data only, and is password-protected. Production (`v*` tags) is set up the same way later.

You do steps 1–8 in hPanel, Zoho and GitHub. Nothing here goes into Git except this guide: keys, passwords and `settings.local.php` stay out.

---

## 1. Subdomain and SSL (hPanel)

1. **Domains → Subdomains**: create `staging`. Note the **folder** hPanel shows for it. You need it in step 5.
2. **Security → SSL**: install the free SSL certificate for `staging.rubyhealthcarecenter.com`.

## 2. PHP 8.3 (hPanel)

1. **Advanced → PHP Configuration**: choose **PHP 8.3** for the site.
2. **PHP extensions**: make sure `gd`, `intl`, `mbstring`, `pdo_mysql`, `opcache`, `zip` and `curl` are ticked.
3. **PHP options**: `memory_limit` at least `256M`.

## 3. Database (hPanel)

**Databases → Management**: create a database and a user for staging (for example `u123_rhc_staging`). Note the database name, user name and password.

## 4. SSH and the deploy key

1. **Advanced → SSH Access**: enable SSH. Note the **host**, **port** and **username**.
2. On your Mac, make a key used only by GitHub Actions:
   ```bash
   ssh-keygen -t ed25519 -C "github-actions-ruby" -f ~/.ssh/ruby_deploy_key -N ""
   pbcopy < ~/.ssh/ruby_deploy_key.pub
   ```
3. hPanel **SSH Access → SSH keys**: add the copied public key.
4. Check you can log in (with the details from step 1):
   ```bash
   ssh -i ~/.ssh/ruby_deploy_key -p PORT USER@HOST "php -v"
   ```
   If it doesn't say **PHP 8.3**, find the 8.3 binary (on Hostinger it is usually `/opt/alt/php83/usr/bin/php`):
   ```bash
   ssh -i ~/.ssh/ruby_deploy_key -p PORT USER@HOST "ls /opt/alt/php83/usr/bin/php && /opt/alt/php83/usr/bin/php -v"
   ```
   Note that path for step 6.

## 5. Server folders

Log in with SSH and create the app folder and the private files folder **outside** the web root:

```bash
mkdir -p ~/rhc-staging/app ~/rhc-staging/private ~/rhc-staging/backups
```

Then point the subdomain's folder (from step 1) at Drupal's `web` folder. Move the empty folder hPanel made aside and replace it with a link:

```bash
SUBDOMAIN_DIR="<folder from step 1>"
mv "$SUBDOMAIN_DIR" "$SUBDOMAIN_DIR.bak"
ln -s ~/rhc-staging/app/web "$SUBDOMAIN_DIR"
```

## 6. GitHub settings

Repository **Settings → Environments → New environment → `staging`**.

**Environment secrets:**

| Secret | Value |
|---|---|
| `SSH_HOST` | host from step 4 |
| `SSH_PORT` | port from step 4 |
| `SSH_USER` | username from step 4 |
| `SSH_PRIVATE_KEY` | the whole of `~/.ssh/ruby_deploy_key` (`pbcopy < ~/.ssh/ruby_deploy_key`) |
| `STAGING_PATH` | full path of `~/rhc-staging/app`, for example `/home/u123456789/rhc-staging/app` |

**Environment variable** (only if `php -v` wasn't 8.3 in step 4):

| Variable | Value |
|---|---|
| `PHP_BIN` | `/opt/alt/php83/usr/bin/php` |

## 7. Zoho app password

Zoho Mail → **My Account → Security → App Passwords**: create one named `Drupal staging`. Copy it for step 8. Check whether your Zoho login page is `zoho.in` or `zoho.com`; the SMTP host is `smtp.zoho.in` or `smtp.zoho.com` to match.

## 8. First deploy and install

1. Merge the staging PR into `main`. GitHub Actions builds the site and copies it to `~/rhc-staging/app`. The last step reports **"Drupal is not installed here yet"**. That is expected the first time.
2. Over SSH, create the settings file (fill in the values from steps 3, 7 and 4):
   ```bash
   cd ~/rhc-staging/app
   cp web/sites/default/settings.local.php.example web/sites/default/settings.local.php
   nano web/sites/default/settings.local.php
   ```
   Change:
   - database name, user, password, and `'host' => 'localhost'`
   - `hash_salt`: paste the output of `openssl rand -hex 32`
   - `trusted_host_patterns` to `['^staging\.rubyhealthcarecenter\.com$']`
   - `file_private_path` to the full path of `~/rhc-staging/private`
   - delete the three "Local development only" lines
   - un-comment the **Zoho** block and the **Staging only** lines, and fill in the app password

   Then lock it: `chmod 444 web/sites/default/settings.local.php`
3. Install:
   ```bash
   PHP_BIN=/opt/alt/php83/usr/bin/php bash scripts/first-install-remote.sh   # leave out PHP_BIN= if php -v was 8.3
   ```
   It prints a one-time admin login link. Open it and set a strong admin password.
4. In GitHub **Actions → Deploy → Re-run jobs**. This time it finishes with "Deploy finished."

## 9. Password-protect staging

Staging must not be public or indexed. In hPanel **Advanced → Password Protect Directories**, protect the subdomain's folder. If hPanel won't protect a linked folder, tell Claude and we'll add the protection in `.htaccess` instead.

## 10. Check

- [ ] `https://staging.rubyhealthcarecenter.com` asks for the staging password, then shows the site with "(STAGING)" in the title
- [ ] All pages load: home, services, doctors, health camp, contact, legal pages
- [ ] Send a call-back request: the email arrives in the Zoho inbox
- [ ] `/user/login` works with the new admin password
- [ ] Push a small change to `main`: Actions deploys it automatically

From now on, every merge into `main` deploys to staging. Production deploys only from a version tag such as `v1.0.0`.
