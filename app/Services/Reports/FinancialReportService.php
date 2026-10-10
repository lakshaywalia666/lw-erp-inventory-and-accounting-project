<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Purchase;
use App\Models\StockLevel;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class FinancialReportService
{
    /** @return array{title:string,columns:array<string,string>,rows:Collection,totals:array<string,mixed>} */
    public function build(string $report, string $from, string $to): array
    {
        return match ($report) {
            'trial-balance' => $this->trialBalance($from, $to),
            'profit-loss' => $this->profitLoss($from, $to),
            'balance-sheet' => $this->balanceSheet($to),
            'day-book' => $this->dayBook($from, $to),
            'cash-bank' => $this->cashBank($from, $to),
            'receivables' => $this->receivables($to),
            'payables' => $this->payables($to),
            'inventory-valuation' => $this->inventoryValuation(),
            'sales-register' => $this->salesRegister($from, $to),
            'customer-item-sales' => $this->customerItemSales($from, $to),
            'purchase-register' => $this->purchaseRegister($from, $to),
            default => throw new \InvalidArgumentException('Unknown report.'),
        };
    }

    public static function allowed(): array
    {
        return [
            'trial-balance' => 'Trial Balance', 'profit-loss' => 'Profit & Loss',
            'balance-sheet' => 'Balance Sheet', 'day-book' => 'Day Book',
            'cash-bank' => 'Cash & Bank Book', 'receivables' => 'Receivables Aging',
            'payables' => 'Payables Aging', 'inventory-valuation' => 'Inventory Valuation',
            'sales-register' => 'Sales Register', 'purchase-register' => 'Purchase Register',
            'customer-item-sales' => 'Customer Item Sales & Stock Sent',
        ];
    }

    private function trialBalance(string $from, string $to): array
    {
        $accounts = $this->accountSums($from, $to)->filter(fn ($account) => (float) $account->debit !== 0.0 || (float) $account->credit !== 0.0);
        $rows = $accounts->map(function ($account): array {
            $net = BigDecimal::of($account->debit)->minus($account->credit)->toScale(2);

            return ['code' => $account->code, 'account' => $account->name, 'debit' => $net->isPositive() ? (string) $net : '0.00', 'credit' => $net->isNegative() ? (string) $net->abs() : '0.00'];
        })->values();

        return $this->report('Trial Balance', ['code' => 'Code', 'account' => 'Account', 'debit' => 'Debit', 'credit' => 'Credit'], $rows, [
            'debit' => $rows->sum(fn ($row) => (float) $row['debit']), 'credit' => $rows->sum(fn ($row) => (float) $row['credit']),
        ]);
    }

    private function profitLoss(string $from, string $to): array
    {
        $rows = $this->accountSums($from, $to)->whereIn('type', ['income', 'expense'])->map(function ($account): array {
            $amount = $account->type === 'income' ? (float) $account->credit - (float) $account->debit : (float) $account->debit - (float) $account->credit;

            return ['section' => str($account->type)->headline()->toString(), 'code' => $account->code, 'account' => $account->name, 'amount' => $amount];
        })->filter(fn ($row) => abs($row['amount']) > 0.00001)->values();
        $income = $rows->where('section', 'Income')->sum('amount');
        $expense = $rows->where('section', 'Expense')->sum('amount');

        return $this->report('Profit & Loss Statement', ['section' => 'Section', 'code' => 'Code', 'account' => 'Account', 'amount' => 'Amount'], $rows, [
            'income' => $income, 'expense' => $expense, 'net_profit' => $income - $expense,
        ]);
    }

    private function balanceSheet(string $to): array
    {
        $accounts = $this->accountSums('1900-01-01', $to);
        $rows = $accounts->whereIn('type', ['asset', 'liability', 'equity'])->map(function ($account): array {
            $amount = $account->type === 'asset' ? (float) $account->debit - (float) $account->credit : (float) $account->credit - (float) $account->debit;

            return ['section' => str($account->type)->headline()->toString(), 'code' => $account->code, 'account' => $account->name, 'amount' => $amount];
        })->filter(fn ($row) => abs($row['amount']) > 0.00001)->values();
        $income = $accounts->where('type', 'income')->sum(fn ($account) => (float) $account->credit - (float) $account->debit);
        $expenses = $accounts->where('type', 'expense')->sum(fn ($account) => (float) $account->debit - (float) $account->credit);
        $profit = $income - $expenses;
        if (abs($profit) > 0.00001) {
            $rows->push(['section' => 'Equity', 'code' => '—', 'account' => 'Current period earnings', 'amount' => $profit]);
        }
        $assets = $rows->where('section', 'Asset')->sum('amount');
        $liabilities = $rows->where('section', 'Liability')->sum('amount');
        $equity = $rows->where('section', 'Equity')->sum('amount');

        return $this->report('Balance Sheet', ['section' => 'Section', 'code' => 'Code', 'account' => 'Account', 'amount' => 'Amount'], $rows, [
            'assets' => $assets, 'liabilities' => $liabilities, 'equity' => $equity, 'difference' => $assets - $liabilities - $equity,
        ]);
    }

    private function dayBook(string $from, string $to): array
    {
        $rows = JournalEntry::query()->withoutDeletedPayments()->with('creator')->withSum('lines as total_debit', 'debit')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->orderBy('entry_date')->orderBy('id')->get()->map(fn ($entry) => [
                'date' => $entry->entry_date->toDateString(), 'number' => $entry->entry_number,
                'type' => str($entry->posting_type)->replace('_', ' ')->headline()->toString(), 'reference' => $entry->reference,
                'description' => $entry->description, 'amount' => $entry->total_debit, 'status' => $entry->status,
            ]);

        return $this->report('Day Book', ['date' => 'Date', 'number' => 'Voucher', 'type' => 'Type', 'reference' => 'Reference', 'description' => 'Description', 'amount' => 'Amount', 'status' => 'Status'], $rows, ['amount' => $rows->sum('amount')]);
    }

    private function cashBank(string $from, string $to): array
    {
        $lines = JournalLine::query()->with(['account', 'journalEntry'])->whereHas('account', fn ($query) => $query->whereIn('subtype', ['cash', 'bank']))
            ->whereHas('journalEntry', fn ($query) => $query->withoutDeletedPayments()->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))->get()
            ->sortBy(fn ($line) => $line->journalEntry->entry_date->format('Y-m-d').str_pad((string) $line->id, 12, '0', STR_PAD_LEFT));
        $running = [];
        $rows = $lines->map(function ($line) use (&$running): array {
            $running[$line->account_id] = ($running[$line->account_id] ?? 0) + (float) $line->debit - (float) $line->credit;

            return ['date' => $line->journalEntry->entry_date->toDateString(), 'account' => $line->account->name, 'voucher' => $line->journalEntry->entry_number, 'description' => $line->journalEntry->description, 'received' => $line->debit, 'paid' => $line->credit, 'balance' => $running[$line->account_id]];
        })->values();

        return $this->report('Cash & Bank Book', ['date' => 'Date', 'account' => 'Account', 'voucher' => 'Voucher', 'description' => 'Description', 'received' => 'Received', 'paid' => 'Paid', 'balance' => 'Running Balance'], $rows, ['received' => $rows->sum('received'), 'paid' => $rows->sum('paid'), 'balance' => array_sum($running)]);
    }

    private function receivables(string $to): array
    {
        $asOf = CarbonImmutable::parse($to);
        $invoices = Invoice::query()->whereDate('invoice_date', '<=', $to)->where('balance_due', '>', 0)
            ->whereNotIn('status', ['draft', 'cancelled', 'returned'])->get();
        $rows = $invoices->groupBy('customer_id')->map(function ($group) use ($asOf): array {
            $row = ['customer_name' => $group->first()->customer_name, 'customer_phone' => $group->first()->customer_phone, 'total_due' => 0, 'current_due' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'days_90_plus' => 0];
            foreach ($group as $invoice) {
                $days = CarbonImmutable::parse($invoice->due_date ?? $invoice->invoice_date)->diffInDays($asOf, false);
                $bucket = match (true) {
                    $days <= 0 => 'current_due', $days <= 30 => 'days_1_30', $days <= 60 => 'days_31_60', $days <= 90 => 'days_61_90', default => 'days_90_plus'
                };
                $row['total_due'] += (float) $invoice->balance_due;
                $row[$bucket] += (float) $invoice->balance_due;
            }

            return $row;
        })->sortByDesc('total_due')->values();

        return $this->report('Receivables Aging', ['customer_name' => 'Customer', 'customer_phone' => 'Phone', 'total_due' => 'Total Due', 'current_due' => 'Current', 'days_1_30' => '1–30 days', 'days_31_60' => '31–60 days', 'days_61_90' => '61–90 days', 'days_90_plus' => '90+ days'], $rows, ['total_due' => $rows->sum('total_due')]);
    }

    private function payables(string $to): array
    {
        $asOf = CarbonImmutable::parse($to);
        $purchases = Purchase::query()->whereDate('purchase_date', '<=', $to)->where('balance_due', '>', 0)->whereNotIn('status', ['draft', 'cancelled'])->get();
        $rows = $purchases->groupBy('supplier_id')->map(function ($group) use ($asOf): array {
            $row = ['supplier_name' => $group->first()->supplier_name, 'total_due' => 0, 'current_due' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'days_90_plus' => 0];
            foreach ($group as $purchase) {
                $days = CarbonImmutable::parse($purchase->due_date ?? $purchase->purchase_date)->diffInDays($asOf, false);
                $bucket = match (true) {
                    $days <= 0 => 'current_due', $days <= 30 => 'days_1_30', $days <= 60 => 'days_31_60', $days <= 90 => 'days_61_90', default => 'days_90_plus'
                };
                $row['total_due'] += (float) $purchase->balance_due;
                $row[$bucket] += (float) $purchase->balance_due;
            }

            return $row;
        })->sortByDesc('total_due')->values();

        return $this->report('Payables Aging', ['supplier_name' => 'Supplier', 'total_due' => 'Total Due', 'current_due' => 'Current', 'days_1_30' => '1–30 days', 'days_31_60' => '31–60 days', 'days_61_90' => '61–90 days', 'days_90_plus' => '90+ days'], $rows, ['total_due' => $rows->sum('total_due')]);
    }

    private function inventoryValuation(): array
    {
        $rows = StockLevel::query()->with(['product', 'location'])->where('quantity', '!=', 0)->get()->map(fn ($level) => [
            'product' => $level->product->name, 'sku' => $level->product->sku, 'location' => $level->location->name,
            'quantity' => $level->quantity, 'average_cost' => $level->average_cost,
            'value' => (string) BigDecimal::of($level->quantity)->multipliedBy($level->average_cost)->toScale(2),
        ]);
        $total = $rows->reduce(
            fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['value']),
            BigDecimal::zero()->toScale(2),
        );

        return $this->report('Inventory Valuation', ['product' => 'Product', 'sku' => 'SKU', 'location' => 'Location', 'quantity' => 'Quantity', 'average_cost' => 'Average Cost', 'value' => 'Value'], $rows, ['value' => (string) $total]);
    }

    private function salesRegister(string $from, string $to): array
    {
        $rows = Invoice::query()->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to)->whereNotIn('status', ['draft', 'cancelled'])->orderBy('invoice_date')->get()->map(fn ($invoice) => [
            'date' => $invoice->invoice_date->toDateString(), 'number' => $invoice->invoice_number, 'customer' => $invoice->customer_name,
            'phone' => $invoice->customer_phone, 'subtotal' => $invoice->subtotal, 'tax' => $invoice->tax_total,
            'total' => $invoice->grand_total, 'paid' => $invoice->amount_paid, 'due' => $invoice->balance_due, 'status' => $invoice->status,
        ]);

        return $this->report('Sales Register', ['date' => 'Date', 'number' => 'Invoice', 'customer' => 'Customer', 'phone' => 'Phone', 'subtotal' => 'Subtotal', 'tax' => 'Tax', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Balance', 'status' => 'Status'], $rows, ['total' => $rows->sum('total'), 'paid' => $rows->sum('paid'), 'due' => $rows->sum('due')]);
    }

    private function customerItemSales(string $from, string $to): array
    {
        $rows = InvoiceItem::query()->with(['invoice', 'product'])
            ->withSum('returnItems as returned_quantity', 'quantity')
            ->whereHas('invoice', fn ($query) => $query->whereDate('invoice_date', '>=', $from)
                ->whereDate('invoice_date', '<=', $to)->whereNotIn('status', ['draft', 'cancelled']))
            ->get()->sortBy(fn ($item) => $item->invoice->invoice_date->format('Y-m-d').str_pad((string) $item->id, 12, '0', STR_PAD_LEFT))
            ->map(function (InvoiceItem $item): array {
                $returned = (float) ($item->returned_quantity ?? 0);

                return [
                    'date' => $item->invoice->invoice_date->toDateString(),
                    'invoice' => $item->invoice->invoice_number,
                    'customer' => $item->invoice->customer_name,
                    'phone' => $item->invoice->customer_phone,
                    'item' => $item->description,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'returned' => $returned,
                    'net_sent' => (float) $item->quantity - $returned,
                    'rate' => $item->rate,
                    'tax_rate' => $item->tax_rate,
                    'tax' => $item->tax_amount,
                    'total' => $item->line_total,
                ];
            })->values();

        return $this->report('Customer Item Sales & Stock Sent', [
            'date' => 'Date', 'invoice' => 'Invoice', 'customer' => 'Customer', 'phone' => 'Phone',
            'item' => 'Item', 'sku' => 'SKU', 'quantity' => 'Quantity Sold', 'returned' => 'Returned',
            'net_sent' => 'Net Sent', 'rate' => 'Rate', 'tax_rate' => 'Tax %', 'tax' => 'Tax', 'total' => 'Line Total',
        ], $rows, [
            'quantity' => $rows->sum(fn ($row) => (float) $row['quantity']),
            'returned' => $rows->sum('returned'), 'net_sent' => $rows->sum('net_sent'),
            'tax' => $rows->sum(fn ($row) => (float) $row['tax']), 'total' => $rows->sum(fn ($row) => (float) $row['total']),
        ]);
    }

    private function purchaseRegister(string $from, string $to): array
    {
        $rows = Purchase::query()->whereDate('purchase_date', '>=', $from)->whereDate('purchase_date', '<=', $to)->whereNotIn('status', ['draft', 'cancelled'])->orderBy('purchase_date')->get()->map(fn ($purchase) => [
            'date' => $purchase->purchase_date->toDateString(), 'number' => $purchase->purchase_number, 'supplier' => $purchase->supplier_name,
            'supplier_invoice' => $purchase->supplier_invoice_number, 'subtotal' => $purchase->subtotal, 'tax' => $purchase->tax_total,
            'total' => $purchase->grand_total, 'paid' => $purchase->amount_paid, 'due' => $purchase->balance_due, 'status' => $purchase->status,
        ]);

        return $this->report('Purchase Register', ['date' => 'Date', 'number' => 'Purchase', 'supplier_invoice' => 'Supplier Invoice', 'supplier' => 'Supplier', 'subtotal' => 'Subtotal', 'tax' => 'Tax', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Due', 'status' => 'Status'], $rows, ['total' => $rows->sum('total'), 'due' => $rows->sum('due')]);
    }

    private function accountSums(string $from, string $to): Collection
    {
        $dateFilter = fn ($query) => $query->whereHas('journalEntry', fn ($query) => $query
            ->withoutDeletedPayments()
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to));

        return Account::query()
            ->withSum(['lines as debit' => $dateFilter], 'debit')
            ->withSum(['lines as credit' => $dateFilter], 'credit')
            ->orderBy('accounts.code')->get();
    }

    private function report(string $title, array $columns, Collection $rows, array $totals): array
    {
        return compact('title', 'columns', 'rows', 'totals');
    }
}
