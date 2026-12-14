# Local setup and deployment

<!-- AI assistance: drafted with Claude (Anthropic); see docs/AI-DECLARATION.md. -->

## Part A — Local development on Windows

### 1. Open the project
1. Unzip `selhomes` somewhere simple, e.g. `C:\dev\selhomes`. Keep your original Netlify files in a separate backup folder.
2. Open the folder in VS Code (or Claude Code): *File → Open Folder → C:\dev\selhomes*.
3. Open a terminal in that folder (*Terminal → New Terminal*).

### 2. Install PHP 8.3+ and MySQL/MariaDB
Easiest: install **XAMPP** (includes PHP and MariaDB) or install PHP from windows.php.net plus **MySQL 8 Community**.
Check versions:
```powershell
php -v          # must be 8.3 or newer
php -m          # must list: pdo_mysql mbstring fileinfo gd openssl curl sodium
mysql --version
```
If an extension is missing, open `php.ini` (shown by `php --ini`) and remove the `;` in front of `extension=pdo_mysql`, `extension=gd`, `extension=fileinfo`, `extension=curl`, `extension=openssl`, `extension=sodium`, `extension=mbstring`, then reopen the terminal.

### 3. Create the database and two accounts
In `mysql -u root -p`:
```sql
CREATE DATABASE selhomes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- account used only for migrations (can change tables)
CREATE USER 'selhomes_migrate'@'localhost' IDENTIFIED BY 'choose-a-strong-password-1';
GRANT ALL PRIVILEGES ON selhomes.* TO 'selhomes_migrate'@'localhost';
-- account the website uses (data only, cannot DROP/CREATE/GRANT)
CREATE USER 'selhomes_app'@'localhost' IDENTIFIED BY 'choose-a-strong-password-2';
GRANT SELECT, INSERT, UPDATE, DELETE ON selhomes.* TO 'selhomes_app'@'localhost';
```

### 4. Configure
```powershell
copy config.example.php config.local.php
php -r "echo bin2hex(random_bytes(32));"     # paste into APP_SECRET
php -r "echo bin2hex(random_bytes(32));"     # paste into BACKUP_KEY
```
Edit `config.local.php`: `DB_USER=selhomes_app`, `DB_PASSWORD`, keep `APP_ENV=local`, `MAIL_TRANSPORT=fake` (emails are written to `storage/tmp/mail-outbox/`). For Paystack testing add your **test** secret key (`sk_test_...`) and `LISTING_FEE_AMOUNT` (e.g. `'150.00'`). Never paste secrets into chat or commit `config.local.php`.

### 5. Create tables, first admin, sample data
```powershell
$env:DB_USER="selhomes_migrate"; $env:DB_PASSWORD="choose-a-strong-password-1"; php tools/migrate.php; Remove-Item Env:DB_USER; Remove-Item Env:DB_PASSWORD
php tools/create-admin.php --invite      # prints a one-time link (password typing on Windows would be visible)
php tools/import-listings.php            # loads the real SELHOMES listings, photos and SOLD examples
```

### 6. Run
```powershell
php -d upload_max_filesize=3M -d post_max_size=32M -S 127.0.0.1:8000 -t public tools/dev-router.php
```
- Public site: http://127.0.0.1:8000
- Staff login: http://127.0.0.1:8000/login.php (open the activation link from step 5 first)
- Stop the server with **Ctrl+C**. After editing files just refresh the browser (no build step). Rerun step 6 if you closed the terminal.

The built-in server is for development only. `.htaccess` and `.user.ini` are ignored by it — test them on staging.

### Troubleshooting
| Symptom | Fix |
|---|---|
| “Something went wrong” on every page | Check `storage/logs/` and the PHP error log; usually a missing config value (the log says which) or wrong DB password. |
| `could not find driver` | Enable `extension=pdo_mysql`. |
| Uploads rejected as “not a valid image” | Enable `extension=gd` with WebP support (`php -r "print_r(gd_info());"`). |
| Uploads larger than 2 MB fail | Start the server with the `-d upload_max_filesize=3M -d post_max_size=32M` flags. |
| Permission denied writing storage | Make sure your user can write to `storage/`. |
| No emails | Expected locally: see `storage/tmp/mail-outbox/`. |

### Tests
```powershell
copy tests\config.test.example.php tests\config.test.php
```
Create `selhomes_test` and `selhomes_restore_test` databases and a `selhomes_test` user with ALL privileges on just those two, then `php tests/run.php`. It refuses to run unless `APP_ENV` is `test` and the DB name contains `test`.

## Part B — Production (cPanel)

**Stop points:** do not migrate DNS, take payments live or import real data until the owner approves. Static Netlify cannot run PHP; if SELHOMES must stay on Netlify, stop and discuss a different architecture.

1. **Confirm hosting**: PHP 8.3+, MySQL/MariaDB, the extensions above, SSL (AutoSSL/Let's Encrypt), cron, backups, and the ability to set the domain's document root (or use `public_html` as below). Confirm the company owns the domain.
2. **Database**: cPanel → *MySQL Databases*: create the database, a migration user (ALL PRIVILEGES) and a runtime user (SELECT, INSERT, UPDATE, DELETE only).
3. **Upload** with cPanel *File Manager* or **SFTP** (FileZilla is fine; never plain FTP):
   - **Preferred:** put the project in `/home/USER/selhomes/` and point the domain's document root at `/home/USER/selhomes/public` (cPanel → *Domains* → document root).
   - **If the document root cannot be changed:** upload the private folders (`app`, `templates`, `database`, `storage`, `tools`, `config.local.php`) directly into `/home/USER/` *next to* `public_html`, and the *contents* of `public/` into `public_html/`. The entry files find `app/` one level up, so no code changes are needed. (Paths below then start at `/home/USER/` instead of `/home/USER/selhomes/`.)
   - Never upload `tests/`, `docs/` or `.git/` into `public_html`.
4. **Config**: create `/home/USER/selhomes/config.local.php` with `APP_ENV=production`, `SITE_URL=https://yourdomain`, the runtime DB user, `MAIL_TRANSPORT=brevo` + API key + verified sender, Paystack **live** secret key only after owner approval, `HSTS=false` until HTTPS is confirmed, then `true`. Permissions: `chmod 600 config.local.php`, `chmod 750 storage`.
5. **Migrate** over SSH (or cPanel Terminal) with the migration user: `DB_USER=... DB_PASSWORD=... php tools/migrate.php`.
6. **First admin**: `php tools/create-admin.php` (password typed hidden). No default credentials exist.
7. **Paystack dashboard**: set the webhook URL to `https://yourdomain/paystack-webhook.php` and the callback is sent automatically by the site.
8. **Cron** (cPanel → *Cron Jobs*):
   ```
   */5 * * * *  php /home/USER/selhomes/tools/retry-mail.php   >/dev/null 2>&1
   15 2 * * *   php /home/USER/selhomes/tools/backup.php       >/dev/null 2>&1
   45 2 * * *   php /home/USER/selhomes/tools/purge.php        >/dev/null 2>&1
   ```
   Download a backup copy off-server weekly; keep `BACKUP_KEY` somewhere safe offline (without it backups cannot be decrypted).
9. **Verify on staging first** (a protected subdomain, no real customer data):
   - `curl -I https://staging.yourdomain/` shows CSP, nosniff, X-Frame-Options, HSTS (once enabled).
   - `https://staging.yourdomain/config.local.php`, `/storage/`, `/app/`, `/.git/`, `/database/schema.sql` all return 403/404.
   - Submit a seller request with a photo, a buyer inquiry, receive the notification email, pay the listing fee with a Paystack **test** card and test Mobile Money number, publish a listing.
   - Run `php tools/restore-test.php` once.
10. **Go live** only after owner sign-off: back up the old site and DNS records, switch DNS, re-run the checks above on the real domain.

**Rollback**: point DNS back to the previous host (Netlify stays untouched until cut-over). Restore a database snapshot only with explicit owner approval, and export any inquiries received since the switch first so none are lost.

## Part C — Ashesi CS server (HTTP-only, ~username folder)

The course server serves `~/public_html` at `http://169.239.251.102:442/~USERNAME`, over plain HTTP, with SSH/SFTP on port 422 and phpMyAdmin at `http://169.239.251.102:442/phpmyadmin`. Treat it as **staging**: synthetic data only, no real customer data.

Layout (the app finds `app/` one level above `public_html`, so no code changes are needed):
```
/home/USERNAME/
  app/  templates/  database/  tools/  tests/  storage/  config.local.php   ← private, not web-served
  public_html/   ← contents of selhomes/public/ (index.php, buy.php, admin/, assets/, css/, js/, .htaccess …)
```
**Do not** copy the project's top-level `.htaccess` into the home folder: Apache may apply it to `public_html` and block the whole site.

Steps:
1. Upload `selhomes.zip` to your home folder with FileZilla using **SFTP**: host `sftp://169.239.251.102`, port `422`.
2. `ssh -C USERNAME@169.239.251.102 -p 422`, then:
   ```bash
   cd ~ && unzip -q selhomes.zip
   mv selhomes/app selhomes/templates selhomes/database selhomes/tools selhomes/tests ~/   # database/ includes listings/ with the photos
   mkdir -p ~/storage && cp selhomes/storage/.htaccess ~/storage/
   cp -r selhomes/public/. ~/public_html/
   cp selhomes/config.example.php ~/config.local.php
   sed -i 's#RewriteBase /#RewriteBase /~USERNAME/#' ~/public_html/.htaccess
   ```
3. Follow `~/mysql_instructions.txt` to change the MySQL password; in phpMyAdmin select your database → **Import** → `database/schema.sql` (it already includes every migration).
4. Edit `~/config.local.php` (`nano ~/config.local.php`): `APP_ENV` `staging`, `FORCE_HTTPS` `false`, `SITE_URL` `http://169.239.251.102:442/~USERNAME`, your DB name/user/password, `STORAGE_PATH` `__DIR__ . '/storage'`, `MAIL_TRANSPORT` `none` (until Brevo is set up), new `APP_SECRET` and `BACKUP_KEY`, Paystack key and fee.
5. `php ~/tools/create-admin.php` then `php ~/tools/import-listings.php` (also upload the `database/listings/` folder).
6. Open the site and `…/login.php`. If every page shows “Internal Server Error”, the server may not allow some `.htaccess` lines: delete the `Options`, `ServerSignature` and `LimitRequestBody` lines in `~/public_html/.htaccess` and retry.

## Part D — Updating the school server with Git (recommended)

One-time:
1. Laptop: push the project to a GitHub repository (`config.local.php` is in `.gitignore` and is never pushed). Later updates: double-click `push.bat`.
2. Server (`ssh -C USERNAME@169.239.251.102 -p 422`): `git clone https://github.com/GITHUB_USER/REPO.git ~/selhomes` (a private repo asks for your GitHub username and a personal access token as the password).
3. `bash ~/selhomes/tools/deploy-school.sh` — the first run creates `~/selhomes/config.local.php`; edit it (`nano`), then run the script again.
4. phpMyAdmin: import `database/schema.sql`. Then `php ~/selhomes/tools/create-admin.php --invite` and `php ~/selhomes/tools/import-listings.php`.

Every update after that: push from the laptop, then on the server run `bash ~/selhomes/tools/deploy-school.sh`.

The script keeps the repository (code, templates, storage, config) in `~/selhomes`, links `~/app` to it, copies `public/` into `~/public_html` and sets `RewriteBase /~USERNAME/`.
