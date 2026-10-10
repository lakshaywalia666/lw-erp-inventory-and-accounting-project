# Accounting rules

## Core rules

- Every posted business transaction produces one balanced journal entry; total debit must equal total credit to two currency decimals.
- Draft and held documents produce no journal and no stock movement.
- Confirmed entries are append-only. Corrections use cancellation/reversal documents with links to the source.
- Journal creation is synchronous inside the same database transaction as the source document and inventory movement.
- Posting accounts come from protected system-role mappings in settings, never from literal account IDs.
- Posting is rejected in locked periods and when a required account mapping is missing.

## Default postings

| Event | Debit | Credit |
|---|---|---|
| Credit sale | Accounts receivable (gross) | Sales revenue (net), output tax |
| Cash sale | Cash/bank (received), accounts receivable (balance) | Sales revenue, output tax |
| Customer receipt | Cash/bank | Accounts receivable/customer |
| Customer advance | Cash/bank | Customer advances liability |
| Credit purchase | Inventory or purchase expense, input tax | Accounts payable |
| Supplier payment | Accounts payable/supplier | Cash/bank |
| Expense | Expense account, recoverable input tax | Cash/bank or payable |
| Sales return/credit note | Sales returns, output tax reversal | Accounts receivable/refund payable |
| Purchase return | Accounts payable | Inventory/purchase return, input tax reversal |
| Inventory sale cost | Cost of goods sold | Inventory asset |
| Stock gain/loss | Inventory asset or stock loss expense | Stock gain income or inventory asset |

## Customer and supplier ledgers

Ledger balances are derived from journal lines with a party reference; they are not a mutable balance column. An opening balance creates an opening journal. Customer debit is owed to the business; customer credit is an advance. Supplier credit is owed by the business.

## Tax and discounts

- Each line is calculated by `MoneyCalculator` using decimal strings and deterministic half-up rounding.
- Exclusive tax: taxable amount is the discounted line amount; tax is added.
- Inclusive tax: taxable amount is `gross / (1 + rate)` and tax is the difference.
- Invoice discounts are allocated proportionally across eligible lines before tax, with final-line remainder correction.
- In India GST mode, intra-state tax splits into configured CGST/SGST components; inter-state uses IGST.
- Rounding differences post to the configured round-off account.

## Inventory costing

Version one uses perpetual weighted-average cost by product and location. Purchase stock-in recalculates average cost; sale stock-out uses the current average as the cost snapshot. Returns use the original source cost when available. Transfers preserve total value.

## Reports

- Trial balance is the signed aggregation of posted journal lines through the report date and must net to zero.
- Profit and loss includes income and expense accounts for the requested period.
- Balance sheet includes assets, liabilities and equity through the report date; current-period profit closes virtually to equity for reporting.
- Receivables/payables are journal-derived and reconciled against open source documents by the integrity checker.

