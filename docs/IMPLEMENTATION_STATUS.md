# Implementation status

The table below records the original ERP baseline as of 2026-08-23. The LW ERP clone restored full routes, permissions, navigation, and invoice controls on 2026-10-03. Its 65 PHP tests, Blade compilation, Alpine validation, frontend build, fresh MySQL migration, and live integrity check passed. The full-access Owner account is active. **Verified** below describes the original baseline; the new client still needs to check business-specific workflows after entering its identity and tax settings.

## Release scope

| Area | Status | Evidence / notes |
|---|---|---|
| Laravel 13 / PHP 8.4.1+ / Blade / Tailwind / Alpine | Verified | Composer install, Vite production build, Blade cache, Pint |
| Hostinger MySQL/MariaDB configuration | Verified | MySQL production template; SQLite is test-only |
| Split public/private Hostinger deployment | Verified | Release builder and allow-list inspection; only browser assets go to `public_html` |
| Authentication and recovery | Verified | Username/email/phone login, throttling, lockout, reset, session controls |
| MFA and transaction PIN | Verified | TOTP, recovery codes, owner security settings, Argon2id hashes |
| Protected Owner and granular RBAC | Verified | Spatie permissions, protected role/user rules, authorization tests |
| Users, roles, audit, security and health admin | Verified | Feature tests and compiled administration views |
| Customers and suppliers | Verified | Normalized phones, duplicate warnings/merge, addresses, notes, tags, archive, opening journals |
| Products, services and catalog | Verified | Categories, brands, units, taxes, images, barcode lookup and archive |
| Inventory | Verified | Locations, weighted-average valuation, stock movements, transfers, adjustments and accounting |
| Sales invoices | Verified | Draft/update/confirm/cancel, exact tax, stock, COGS, journals, snapshots and PDF |
| Quotations | Implemented | CRUD, PDF, cancellation and one-time conversion to draft invoice |
| Sales returns / credit notes | Verified | Repeated partial/full returns, stock restoration, balance and journal updates |
| Purchases and purchase returns | Verified | Draft/confirm/cancel, partial/full returns, AP, tax, inventory and valuation journals |
| Customer and supplier payments | Verified | Partial allocation, advances, cancellation/reversal and PDF receipt/voucher |
| Expenses and private attachments | Verified | Private storage, balanced posting and reversal |
| Double-entry accounting | Verified | Default chart, cash/bank accounts, vouchers, immutable balanced journals and reversals |
| Financial controls | Verified | Financial years, period lock/reopen and control-account restrictions |
| Accounting reports | Verified | Day book, cash/bank book, ledgers, trial balance, P&L and balance sheet |
| Operational reports | Verified | Aging, valuation, sales, purchases, expense summary and dashboard metrics |
| Exports | Verified | CSV, PDF, genuine XLSX reports, customer workbook and complete business workbook |
| Global search and command palette | Verified | Permission-aware search including phones, references, barcodes and exact amounts |
| Backups and restore | Verified | Streaming gzipped NDJSON, SHA-256 validation, password-gated restore and retention |
| Scheduler and integrity checker | Verified | Scheduled heartbeat/backups/checks; ledger, numbering and stock integrity commands |
| Responsive UI / dark mode / PWA | Implemented | Responsive Blade UI, accessible navigation, HTTPS-only service worker, offline shell only |
| Security hardening | Verified | CSP and security headers, CSRF, validation, ULID route keys, no-index and private storage |
| Hostinger release documentation | Verified | Deployment guide, production environment template and package builder |

## Deliberately deferred extensions

These are expansion seams from the master specification, not active release features: batch/expiry inventory, generalized CSV/XLSX imports, custom fields, saved filters/favorites, configurable invoice designer, recurring document templates, multi-step approval workflows, full POS hold/resume and daily closing, outbound email/WhatsApp integrations, and user-customizable dashboards. No menu item or button pretends these extensions are available.

## Acceptance gate

The release gate is:

1. Fresh migrations and seeders complete.
2. The full automated test suite passes.
3. Pint, Blade compilation, and the frontend production build pass.
4. `app:integrity-check` reports no errors.
5. The Hostinger release contains no application secrets or private data in `public_html`.
6. Desktop and mobile browser smoke checks pass for login, dashboard, navigation, and core forms.

The exact command results are recorded in the final development handoff, not hard-coded here, so this document does not become misleading after future changes.
