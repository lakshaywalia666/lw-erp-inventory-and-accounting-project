# LW ERP

A private, single-business ERP for LW ERP. It is built with Laravel 13, PHP 8.4.1+, Blade, Tailwind CSS, Alpine.js, and MySQL/MariaDB. The application covers customers, suppliers, stock, quotations, sales, purchases, expenses, payments, accounting, reports, audit, security, exports, and administration.

The project is deliberately split:

```text
GM-MOHIT/private/business-erp/                  Laravel app, .env, vendor, storage, backups
GM-MOHIT/public_html/                           index.php and public browser assets only
```

Never upload the full Laravel project, `.env`, `storage`, backups, or private attachments into `public_html`.

## Requirements

- PHP 8.4.1 or newer with PDO MySQL, mbstring, openssl, tokenizer, XML, ctype, JSON, fileinfo, GD, ZIP, and intl
- MySQL 8 or Hostinger MariaDB
- Composer 2
- Node.js 20+ and npm/pnpm for building frontend assets
- HTTPS in production

## Local installation

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create a database, update `DB_*` in `.env`, then run:

```bash
php artisan migrate --force
php artisan app:create-owner
npm install
npm run build
php artisan storage:link
php artisan serve
```

Open `http://localhost:8000`. The owner command creates the protected Owner role, permissions, default accounts, payment methods, stock location, and first financial year.

## Hostinger deployment

Build the ready-to-upload split package on Windows:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/build-hostinger-release.ps1
```

The output is `release/hostinger/`:

- Upload `private/business-erp` outside the domain document root.
- Upload only the contents of `public_html` into Hostinger's `public_html`.
- Keep `private/business-erp` beside `public_html`, or set `ERP_PRIVATE_PATH` in the web server environment if the private application is installed elsewhere.
- Copy `.env.hostinger.example` to `.env` in the private application folder and add the MySQL credentials supplied by hPanel.
- Set `PUBLIC_PATH` to the absolute Hostinger `public_html` directory.
- Set `APP_URL` to the HTTPS domain, `APP_ENV=production`, `APP_DEBUG=false`, `APP_FORCE_HTTPS=true`, and `SESSION_SECURE_COOKIE=true`.

From the private application directory, run:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan app:create-owner
php artisan storage:link
php artisan optimize
```

Add this hPanel cron job every minute, using the paths shown by your Hostinger account:

```cron
* * * * * /usr/bin/php /home/ACCOUNT/domains/YOUR-DOMAIN/private/business-erp/artisan schedule:run >/dev/null 2>&1
```

Full instructions and checks are in [docs/HOSTINGER_DEPLOYMENT.md](docs/HOSTINGER_DEPLOYMENT.md).

## Operations

```bash
php artisan app:backup --type=database
php artisan app:backup --type=config
php artisan app:integrity-check
php artisan schedule:list
```

Backups and uploaded documents stay on the private storage disk. The Owner can create, verify, download, restore, and remove backups from the administration screen. Restore requires the owner's password plus an explicit confirmation phrase. Copy backups off-host regularly; an on-server backup alone does not protect against an account or disk failure.

## Verification

```bash
php artisan config:clear
php artisan test
php vendor/bin/pint --test
npm run build
php artisan view:cache
php artisan app:integrity-check
```

The feature tests exercise authentication, authorization, customer/supplier opening balances, stock movement and valuation, invoices, returns, purchases, expenses, payments, accounting reports, backup/restore, global search, and security controls.

## Security notes

- The application is private and sends `noindex` controls.
- Passwords use Argon2id; MFA, recovery codes, transaction PINs, login throttling, lockout, session revocation, audit logs, and security events are supported.
- All state-changing web requests use CSRF protection and server-side authorization.
- Financial operations use database transactions and balanced immutable journals; cancellations create reversals.
- Confirmed documents retain customer, item, tax, and business snapshots for stable historical output.
- Do not commit `.env`, database dumps, production uploads, logs, or backup files.

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Database schema](docs/DATABASE_SCHEMA.md)
- [Accounting rules](docs/ACCOUNTING_RULES.md)
- [Permissions](docs/PERMISSIONS.md)
- [Security](docs/SECURITY.md)
- [Implementation status](docs/IMPLEMENTATION_STATUS.md)
- [Hostinger deployment](docs/HOSTINGER_DEPLOYMENT.md)

This is a private business application. Production operators are responsible for their tax configuration, statutory compliance, retention policy, and independent backups.
