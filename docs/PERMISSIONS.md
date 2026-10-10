# Roles and permissions

Permissions use stable `module.action` slugs. UI visibility follows permissions for usability; policies and middleware are authoritative.

## Default role intent

| Role | Scope |
|---|---|
| Owner | All permissions, owner security, period reopening, restore and complete export. Protected from removal by other users. |
| Administrator | Operational administration excluding owner identity, owner MFA, restore and destructive security controls. |
| Accountant | Accounts, vouchers, ledgers, payments, periods and financial reports; no owner security. |
| Billing Staff | Customers, invoices, quotations, receipts and permitted discounts. |
| Inventory Manager | Catalog, purchases, locations, stock movements and inventory reports. |
| Viewer | Read-only dashboard and explicitly granted views/reports. |

## Permission catalog

```text
dashboard.view
customers.view customers.create customers.edit customers.merge customers.archive customers.export
suppliers.view suppliers.create suppliers.edit suppliers.archive suppliers.export
products.view products.create products.edit products.archive products.prices
inventory.view inventory.adjust inventory.transfer inventory.reconcile inventory.export
quotations.view quotations.create quotations.edit quotations.convert quotations.cancel quotations.export
invoices.view invoices.create invoices.edit invoices.confirm invoices.cancel invoices.return invoices.export
purchases.view purchases.create purchases.edit purchases.confirm purchases.cancel purchases.return purchases.export
payments.view payments.create payments.edit payments.cancel payments.allocate payments.export
expenses.view expenses.create expenses.edit expenses.cancel expenses.export
accounting.view accounting.post accounting.vouchers accounting.periods accounting.reopen accounting.settings
reports.view reports.financial reports.export
users.view users.create users.edit users.disable users.sessions
roles.view roles.create roles.edit roles.delete
settings.view settings.edit settings.security
audit.view audit.export
backup.view backup.create backup.download backup.restore backup.delete
security.view security.manage
health.view
```

Custom roles may contain any non-owner-only permission. The permission seeder is idempotent and updates defaults without removing administrator changes.

## Additional policy rules

- Viewer and users lacking a mutation permission cannot change records even through a direct request.
- Role-based maximum discount percentages are enforced in invoice validation/service code.
- Backdated documents, negative stock, credit limit overrides and high discounts can require explicit approval.
- Only an owner can assign the Owner role, reopen a locked year, restore a backup, manage owner security or export the complete business dataset.
- A user cannot elevate their own role without `roles.edit`, and all role/permission changes are audited.

