# EduPortal Production Deployment & Disaster Recovery Guide (§3, T-16.7)

This guide covers deploying **EduPortal** to a production Ubuntu/Debian VPS using **Nginx**, **PHP 8.3 PHP-FPM**, **MySQL 8**, **Redis**, **Supervisor** (priority queue workers & **Laravel Reverb** WebSockets), **ClamAV**, **Cron**, **HTTPS (Let's Encrypt)**, **50 MB upload limits**, and a **verified backup restore runbook**.

Ready-to-use configuration templates live under [`deploy/`](../deploy):
- [`deploy/nginx/eduportal.conf`](../deploy/nginx/eduportal.conf)
- [`deploy/php/99-eduportal.ini`](../deploy/php/99-eduportal.ini)
- [`deploy/php/eduportal-fpm.conf`](../deploy/php/eduportal-fpm.conf)
- [`deploy/supervisor/eduportal-workers.conf`](../deploy/supervisor/eduportal-workers.conf)
- [`deploy/cron/eduportal.cron`](../deploy/cron/eduportal.cron)

---

## 1. Server Prerequisites

Install required system packages on Ubuntu 24.04 LTS:

```bash
sudo apt update && sudo apt install -y \
  nginx mysql-server redis-server supervisor certbot python3-certbot-nginx \
  clamav clamav-daemon unzip git curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-redis php8.3-gd \
  php8.3-mbstring php8.3-xml php8.3-zip php8.3-curl php8.3-bcmath php8.3-intl
```

Enable ClamAV daemon TCP/socket scanning (`CLAMAV_HOST=127.0.0.1`, `CLAMAV_PORT=3310`) so `ScanFileAsset` can virus-scan uploaded submissions, slips, and lecture files asynchronously.

---

## 2. Application Build & Production `.env` Hardening

Deploy code into `/var/www/eduportal` owned by `www-data:www-data`:

```bash
cd /var/www/eduportal
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Verify critical production settings in `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://portal.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=eduportal
DB_USERNAME=eduportal_user
DB_PASSWORD="<strong-secret>"

SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_SECURE_COOKIE=true

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=120
REDIS_QUEUE_AFTER_COMMIT=true

# Priority queue channels (§15)
PORTAL_QUEUE_SCANS=scans
PORTAL_QUEUE_NOTIFICATIONS=notifications
PORTAL_QUEUE_MAINTENANCE=maintenance

FILESYSTEM_DISK=private
CLAMAV_HOST=127.0.0.1
CLAMAV_PORT=3310

BROADCAST_CONNECTION=reverb
REVERB_APP_ID="<generated-id>"
REVERB_APP_KEY="<generated-key>"
REVERB_APP_SECRET="<generated-secret>"
REVERB_HOST="portal.example.com"
REVERB_PORT=443
REVERB_SCHEME=https
```

Ensure private storage, temp chunk directory, and backups directory permissions are locked down:

```bash
sudo chown -R www-data:www-data /var/www/eduportal/storage /var/www/eduportal/bootstrap/cache
sudo chmod -R 775 /var/www/eduportal/storage /var/www/eduportal/bootstrap/cache
```

Run database migrations, roles/permissions seeder, and Laravel optimization caches:

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=SuperAdminSeeder --force
php artisan storage:link
php artisan optimize
```

> **Security Reminder:** Never seed `DemoDataSeeder` in live production (`PORTAL_SEED_DEMO=false`), and rotate the seeded `superadmin@portal.local` password + enable 2FA immediately on first sign-in.

---

## 3. PHP-FPM & 50 MB Upload Limits

EduPortal enforces a **50 MB maximum file size** at application validation (`portal_setting('uploads.max_size_mb', 50)`), backed by Resumable.js chunked uploads (`1 MB–5 MB` chunks). Configure PHP-FPM, PHP INI, and Nginx together so large single/chunk uploads never hit `413 Content Too Large` or timeouts:

1. Copy [`deploy/php/99-eduportal.ini`](../deploy/php/99-eduportal.ini) to both FPM and CLI:
   ```bash
   sudo cp deploy/php/99-eduportal.ini /etc/php/8.3/fpm/conf.d/99-eduportal.ini
   sudo cp deploy/php/99-eduportal.ini /etc/php/8.3/cli/conf.d/99-eduportal.ini
   ```
2. Copy [`deploy/php/eduportal-fpm.conf`](../deploy/php/eduportal-fpm.conf) and restart PHP-FPM:
   ```bash
   sudo cp deploy/php/eduportal-fpm.conf /etc/php/8.3/fpm/pool.d/eduportal.conf
   sudo systemctl restart php8.3-fpm
   ```
   Key values applied:
   - `upload_max_filesize = 50M`
   - `post_max_size = 55M`
   - `max_execution_time = 120`
   - `memory_limit = 256M`
   - Nginx `client_max_body_size 64M;`

---

## 4. Nginx & HTTPS (TLS)

1. Install the Nginx vhost [`deploy/nginx/eduportal.conf`](../deploy/nginx/eduportal.conf):
   ```bash
   sudo cp deploy/nginx/eduportal.conf /etc/nginx/sites-available/eduportal.conf
   sudo ln -s /etc/nginx/sites-available/eduportal.conf /etc/nginx/sites-enabled/eduportal.conf
   sudo rm -f /etc/nginx/sites-enabled/default
   ```
2. Provision TLS certificates via Certbot (after pointing DNS to your server):
   ```bash
   sudo certbot certonly --webroot -w /var/www/eduportal/public -d portal.example.com
   sudo nginx -t && sudo systemctl reload nginx
   ```
3. Verify automatic HTTPS renewal and security headers (`Strict-Transport-Security`, `Content-Security-Policy`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`) emitted by Laravel's `SecurityHeaders` middleware:
   ```bash
   sudo certbot renew --dry-run
   curl -I https://portal.example.com/login
   ```
   Nginx also proxies `/app` and `/apps` to `127.0.0.1:8080` for **Laravel Reverb** over `wss://`, blocks direct HTTP access to dotfiles (`.env`, `.git`) and `storage/app/`, and serves Vite `/build/` bundles with `Cache-Control: public, immutable`.

---

## 5. Supervisor (Queue Workers & Laravel Reverb)

Install [`deploy/supervisor/eduportal-workers.conf`](../deploy/supervisor/eduportal-workers.conf) so background queues (`scans`, `notifications`, `maintenance`, `default`) and the Reverb WebSocket server run continuously and restart on failure:

```bash
sudo cp deploy/supervisor/eduportal-workers.conf /etc/supervisor/conf.d/eduportal-workers.conf
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

During code deployments, gracefully restart workers after `php artisan optimize`:

```bash
php artisan queue:restart
sudo supervisorctl restart eduportal-worker:*
sudo supervisorctl restart eduportal-reverb
```

---

## 6. Cron Scheduler

Register Laravel's single-minute scheduler cron entry (`www-data`) using [`deploy/cron/eduportal.cron`](../deploy/cron/eduportal.cron):

```bash
sudo crontab -u www-data deploy/cron/eduportal.cron
sudo crontab -u www-data -l
```

All scheduled jobs in [`routes/console.php`](../routes/console.php) (`backup:clean` at `01:00`, `backup:run` at `01:30`, `backup:monitor` at `02:30`, deadline reminders, chat retention, announcements, absence & fee alerts) execute automatically through this entry.

---

## 7. Tested Backup & Disaster Recovery Restore Runbook

Backups are managed by `spatie/laravel-backup` ([`config/backup.php`](../config/backup.php)) writing encrypted/private `.zip` archives to the `backups` disk (`storage/app/backups/<backup-name>/YYYY-MM-DD-HH-MM-SS.zip`). Each archive contains:
- `db-dumps/*.sql` (full relational database dump)
- `storage/app/private/...` (student photos, payment slips, receipts, lecture files)
- `config/` & application metadata (excluding `vendor/`, `node_modules/`, `logs/`)

### Automated Verification in CI
The restore procedure is continuously verified by [`tests/Feature/BackupRestoreTest.php`](../tests/Feature/BackupRestoreTest.php), which creates realistic portal rows and private files, generates a backup ZIP archive on the `backups` disk, simulates full data loss (table truncation + private storage deletion), restores both database and private storage from the archive, and asserts zero data loss.

### Production Manual Restore Procedure

Always verify backups regularly by restoring onto a staging server or recovery directory before touching production:

1. **Enter Maintenance Mode & Pause Workers:**
   ```bash
   cd /var/www/eduportal
   php artisan down --secret="recovery-bypass-token"
   sudo supervisorctl stop eduportal-worker:*
   ```

2. **Snapshot Current Broken State (Safety Precaution):**
   ```bash
   mkdir -p /tmp/eduportal-pre-restore
   cp -a storage/app/private /tmp/eduportal-pre-restore/private-old
   ```

3. **Unpack the Verified Backup Archive:**
   ```bash
   ARCHIVE="/var/www/eduportal/storage/app/backups/EduPortal/2026-12-07-01-30-00.zip"
   mkdir -p /tmp/eduportal-restore
   unzip -q "$ARCHIVE" -d /tmp/eduportal-restore
   ```

4. **Restore the MySQL Database:**
   ```bash
   mysql -u eduportal_user -p eduportal < /tmp/eduportal-restore/db-dumps/mysql-eduportal.sql
   ```

5. **Restore Private Uploaded Files (`storage/app/private`):**
   ```bash
   rsync -av --delete /tmp/eduportal-restore/storage/app/private/ /var/www/eduportal/storage/app/private/
   sudo chown -R www-data:www-data /var/www/eduportal/storage/app/private
   ```

6. **Verify Integrity, Clear Stale Caches, and Bring Portal Online:**
   ```bash
   php artisan migrate:status
   php artisan optimize:clear
   php artisan optimize
   php artisan backup:monitor
   sudo supervisorctl start eduportal-worker:*
   php artisan up
   rm -rf /tmp/eduportal-restore
   ```

7. **Post-Restore Smoke Checks:**
   - Sign in as Admin (`/admin/dashboard`) and inspect `/admin/backups`.
   - Open `/admin/reports` and verify recent student, attendance, and payment counts match expectations.
   - Verify a signed private file download (`/files/download/{uuid}`) or Student ID Card PDF (`/admin/students/{student}/id-card`) renders cleanly.
