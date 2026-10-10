# Hostinger Business Hosting deployment

## Requirements

- PHP 8.4.1 or newer with Ctype, cURL, DOM, Fileinfo, Filter, GD, Hash, Intl, Mbstring, OpenSSL, PDO MySQL, Session, Tokenizer, XML and Zip.
- MariaDB/MySQL database and credentials created first in hPanel.
- Composer 2 (`composer2` on hosts that expose that command) and Node only for a build machine. Production does not need Node after `public_html/build` is uploaded.
- HTTPS certificate and a cron facility.

## Safe directory layout

Keep Laravel in `private/business-erp` beside the domain's `public_html`. Set `PUBLIC_PATH` in `.env` to the absolute `public_html` path. The public entry point resolves the sibling private directory; set `ERP_PRIVATE_PATH` in the web server environment only when using another layout. Never expose the project root, `.env`, `storage`, `vendor`, database dumps or backups.

Generate the two-folder upload package on Windows with:

```powershell
./scripts/build-hostinger-release.ps1
```

The builder excludes local SQLite files, logs, sessions, cached views, uploads and backups from both upload folders. It creates empty Laravel runtime directories in the private package.

## Installation

1. Create the MariaDB/MySQL database, user and password in hPanel and grant that user access.
2. Upload the release, including a locally built `public_html/build` directory, or build assets before upload.
3. Copy `.env.example` to `.env` and configure at minimum:

```env
APP_NAME="LW ERP"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://business.example.com
APP_FORCE_HTTPS=true
PUBLIC_PATH=/home/ACCOUNT/domains/YOUR-DOMAIN/public_html

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
```

4. From the project directory run:

```bash
composer2 install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan app:create-owner
php artisan optimize
```

5. Ensure `storage` and `bootstrap/cache` are writable by the PHP process. Do not make the entire project world-writable.
6. Configure the domain to serve `public_html/index.php`, enable HTTPS, then validate `/admin/health` while signed in as Owner.

## Cron

Add one hPanel cron entry running every minute (adapt the absolute PHP and project paths shown by hPanel):

```bash
cd /home/ACCOUNT/domains/YOUR-DOMAIN/private/business-erp && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

No resident queue worker is required; release configuration uses the synchronous queue unless the hosting plan supports a safe scheduled queue drain.

## Updating

Take and verify a backup, enable maintenance mode, upload the release, install locked production dependencies, run migrations, rebuild caches, run the integrity check, then disable maintenance mode:

```bash
php artisan down --retry=60
composer2 install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan app:integrity-check
php artisan up
```

## Deployment checklist

- [ ] Domain and document root configured to `public`
- [ ] HTTPS active and forced
- [ ] Supported PHP version and extensions selected
- [ ] Database and least-privilege user created
- [ ] `.env` configured and not web-accessible
- [ ] `APP_DEBUG=false` and application key generated
- [ ] Locked dependencies installed and assets built
- [ ] Migrations completed and owner created
- [ ] Private storage and writable directories configured
- [ ] Cron configured and last-run health check passing
- [ ] Backup created, downloaded and restore procedure tested safely
- [ ] Invoice/receipt PDF and XLSX export tested
- [ ] Mobile layouts and all default roles tested
- [ ] Integrity checker and full automated suite passing
