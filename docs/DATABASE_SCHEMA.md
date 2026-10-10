# Database schema plan

## Conventions

- MariaDB/MySQL production schema; SQLite is used only by the automated test suite.
- `id BIGINT UNSIGNED` is the relational key. Public routes use a unique 26-character ULID.
- Monetary columns are `DECIMAL(18,2)`; quantities are `DECIMAL(18,4)`; unit costs are `DECIMAL(18,6)`.
- Foreign keys are restrictive for financial history. Master records use status/archive flags where deletion would break history.
- Search columns and foreign keys are indexed. Human document numbers have database unique constraints.

## Foundation

| Table | Purpose and important constraints |
|---|---|
| `users` | Identity, email/username/phone login, status, lockout, MFA, transaction PIN and last login. Email and username unique; normalized phone indexed. |
| `roles`, `permissions` | Stable role/permission slugs. Owner role is protected. |
| `role_user`, `permission_role` | Unique composite grants. |
| `business_settings` | Typed configuration key/value records and private asset paths. |
| `number_sequences` | Document type, prefix/suffix, width, next number, FY reset. Unique per type/year; row locked during allocation. |
| `financial_years`, `period_locks` | Date boundaries, current year and granular locks/reopening audit. |
| `audit_logs`, `security_events` | Actor, action, target, before/after metadata, request data and timestamps. |
| `sessions` | Database sessions so owners can revoke user sessions. |

## Parties and catalog

| Table | Purpose and important constraints |
|---|---|
| `customers` | ULID/code, normalized phone identity, contact/tax fields, credit terms, opening balance, status and merge target. Active primary phone unique by default. |
| `customer_addresses`, `customer_notes` | Structured addresses and timestamped notes. |
| `suppliers` | ULID/code, normalized contact fields, tax identity, opening balance and credit terms. |
| `tags`, `customer_tag` | Reusable tags with unique names and unique assignments. |
| `custom_field_definitions`, `custom_field_values` | Validated module-specific additional fields. |
| `categories`, `brands`, `units` | Hierarchical categories, brands and optional unit conversion base/factor. |
| `tax_rates` | Configurable tax components and effective status; rates are never hardcoded. |
| `products` | Product/service catalog, SKU/barcode uniqueness, prices, tax, reorder levels, batch flag and lifecycle status. |
| `price_levels`, `product_prices`, `customer_product_prices` | General and customer-specific effective prices. |

## Inventory

| Table | Purpose and important constraints |
|---|---|
| `stock_locations` | Active warehouse/shop/office locations. |
| `stock_levels` | One row per product/location with quantity and average cost; unique composite key. |
| `stock_movements` | Immutable before/change/after, value/cost, typed source, reason and actor. |
| `stock_batches` | Optional batch, manufacture/expiry and location quantities. |
| `stock_transfers`, `stock_transfer_items` | Paired transfer document and item movements. |

## Trading and cash

| Table | Purpose and important constraints |
|---|---|
| `quotations`, `quotation_items` | Estimate/proforma/order snapshots convertible to invoices. |
| `invoices`, `invoice_items` | Unique number; party/business snapshots; status, totals and immutable line snapshots. |
| `sales_returns`, `sales_return_items`, `credit_notes`, `credit_note_items` | Referenced, partial/full reversal documents. |
| `purchases`, `purchase_items` | Supplier snapshots, unique internal number, supplier invoice reference and cost/tax snapshots. |
| `purchase_returns`, `purchase_return_items` | Referenced stock/AP reversals. |
| `payment_methods`, `payments`, `payment_allocations` | Customer/supplier money movements and many-to-many invoice allocation. Allocation cannot exceed either open document or payment. |
| `expense_categories`, `expenses` | Categorized expense, tax, payment account, vendor and attachment linkage. |
| `bank_accounts` | Cash/bank/UPI/other operational accounts mapped to accounting accounts. |

## Accounting

| Table | Purpose and important constraints |
|---|---|
| `accounts` | Hierarchical chart of accounts with type, code, normal balance and system role. |
| `journal_entries` | Date/reference/source, status, description and creator; unique source posting. |
| `journal_lines` | Account, optional customer/supplier, debit or credit and memo. Database checks prevent negative values; service enforces balance. |
| `voucher_types` | Configurable receipt/payment/contra/journal numbering and behavior. |

## Operations

| Table | Purpose and important constraints |
|---|---|
| `attachments` | Polymorphic private-disk metadata; never stores files below `public`. |
| `notifications` | Laravel database notifications. |
| `saved_filters`, `favorites` | User-owned productivity preferences. |
| `backup_records` | Backup path, encrypted flag, checksum, size, status and audit metadata. |
| `daily_closings` | Expected/actual cash and difference by location/date. |

## Critical transaction invariants

1. Allocating a number, confirming a document, changing inventory and creating the journal occur in one database transaction.
2. `journal_lines` for a posted entry total to identical debits and credits.
3. Stock is changed only by inserting a `stock_movement` while holding the relevant `stock_levels` row lock.
4. Confirmed line snapshots are never recomputed from current products or parties.
5. Payment allocations total no more than the payment amount and no more than each document balance.
6. Locked periods reject create, update, cancel and reverse operations unless explicitly reopened by an authorized owner.

