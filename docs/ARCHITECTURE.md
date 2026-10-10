# LW ERP ERP architecture

## Goals and constraints

LW ERP ERP is a private, single-business Laravel 13 application targeting PHP 8.4.1+, MariaDB/MySQL, and ordinary shared hosting. It uses server-rendered Blade views, progressive enhancement with Alpine.js, Tailwind CSS, and small `fetch` endpoints. No feature depends on Docker, Redis, a resident queue worker, Elasticsearch, or root access.

The application name and all business identity fields are settings, never source-code branding. Financial correctness, authorization, auditability, and transactional consistency take precedence over convenience.

## Runtime boundaries

```text
Browser
  -> web middleware (cookies, CSRF, security headers, auth, account status)
  -> controllers / form requests / policies
  -> application services (transaction boundary and business rules)
  -> Eloquent models / query objects
  -> MariaDB or MySQL

Scheduled Hostinger cron
  -> php artisan schedule:run
  -> synchronous scheduled commands (backup, overdue status, alerts, cleanup)
```

Views never post accounting or stock directly. Controllers validate and authorize, then call a service. Services own transaction boundaries and lock rows when allocating sequences, stock, payments, or journal postings.

## Modules

- Foundation: authentication, users, roles, permissions, settings, audit, financial periods.
- Parties: customers, suppliers, addresses, tags, notes, duplicate detection and merging.
- Catalog: categories, brands, units, products, price levels and tax rates.
- Inventory: locations, stock levels, movements, transfers and weighted-average valuation.
- Sales: quotations, invoices, returns, credit notes, receipts and allocations.
- Purchases: purchase bills, supplier returns and payments.
- Expenses: expense categories, expenses and private attachments.
- Accounting: chart of accounts, balanced journals, vouchers, ledgers and period locks.
- Reporting: operational and financial reports, CSV, XLSX and PDF exports.
- Administration: backups, health, security sessions, audit and configuration.
- Productivity: global search, command palette, saved filters, favorites and notifications.

## Application services

- `MoneyCalculator`: decimal normalization, discounts, taxes, rounding and totals.
- `NumberSequenceService`: row-locked, unique document numbering.
- `JournalService`: validates and writes balanced immutable entries.
- `InventoryService`: writes movements and atomically maintains stock levels and cost.
- `SalesInvoiceService`: confirms/cancels/returns invoices and coordinates stock and journals.
- `PurchaseService`: confirms/cancels/returns purchases and coordinates stock and journals.
- `PaymentService`: records receipts/payments and allocations with journals.
- `CustomerMergeService`: reassigns all references and records the merge without deleting history.
- `ExportService`: permission-protected streaming exports with audit records.
- `BackupService`: creates database/application backups outside the public directory.

## Data conventions

- Internal relations use unsigned bigint keys; externally addressable records also use immutable ULIDs.
- Money uses `DECIMAL(18,2)` and quantities/cost calculations use `DECIMAL(18,4)` or `DECIMAL(18,6)`.
- Timestamps are UTC; presentation uses the configured business timezone.
- Confirmed financial documents are cancelled or reversed, not physically deleted.
- Documents and line items store party, business, product, price, tax and cost snapshots.
- Important records carry creator/updater and cancellation metadata.
- Settings are cached per request and invalidated on change.

## Extension approach

All accounting-producing workflows use the same services. A future POS, API, branch, recurring invoice, or portal therefore calls the existing confirmation services instead of owning separate posting logic. `business_id` is intentionally deferred for the single-business first release; adding multi-business later requires a scoped migration rather than premature tenancy complexity.

