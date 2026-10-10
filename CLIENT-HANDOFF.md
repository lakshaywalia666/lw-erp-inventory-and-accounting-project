# LW ERP ERP handoff

This is a fresh full ERP source copy for LW ERP. It includes customers, suppliers, products, inventory, quotations, invoices, purchases, expenses, payments, accounting, reports, exports, security, and administration. Quotation and expense routes and permissions are enabled. Invoice entry includes due dates, addresses, line and invoice discounts, shipping, tax mode, stock locations, notes, and terms.

No previous client's `.env`, database, backups, uploads, logs, or accounts are included. The release archives exclude installed PHP dependencies; the new site installed them from `composer.lock`. The new database is `u769943893_gm_mohit`.

## Live deployment

The app is deployed at `https://lightgrey-dolphin-979889.hostingersite.com/`. Its private app is at `/home/u769943893/domains/lightgrey-dolphin-979889.hostingersite.com/private/business-erp`; only browser files are in the sibling `public_html`. PHP 8.4, a unique application key, the new MySQL connection, migrations, catalog/accounting/permission seeders, the storage link, and Laravel caches are configured. The database was fresh at migration time. The integrity check passed.

Local checks passed: 65 PHPUnit tests (438 assertions), Blade compilation, 201 Alpine expressions, and the Vite build. The HTTPS login and built CSS asset returned 200; direct requests to `.env` and the private path returned 403.

## Owner account and remaining handoff

The active full-access Owner username is `lakshay`. Its password was supplied directly by the requester and is not stored in this handoff. The temporary email is `lakshay@lightgrey-dolphin-979889.hostingersite.com`; replace it with a working mailbox in the account settings. No phone was provided.

1. Sign in and enter the company's tax ID, contact details, address, logo, state, and tax setup in Settings.
2. Configure a real mail transport if password reset email must be delivered; the current setting logs mail locally.
3. In hPanel, configure a cron job for this website to run `cd /home/u769943893/domains/lightgrey-dolphin-979889.hostingersite.com/private/business-erp && /opt/alt/php84/usr/bin/php artisan schedule:run` once per minute. SSH exposes `crontab` as a read-only display command. The scheduler passed a manual run, but the recurring cron job is not yet installed. Copy backups off the hosting account.
4. With the Owner account, verify quotations, invoice posting, purchases, expenses, reports, PDF/XLSX exports, backup and restore, and mobile navigation using the new database.

Tax ID, contact details, logo, and tax setup remain to be provided by the client.

The source contains several deliberately deferred extensions listed in `docs/IMPLEMENTATION_STATUS.md`. They have no working UI and are not presented as completed features.
