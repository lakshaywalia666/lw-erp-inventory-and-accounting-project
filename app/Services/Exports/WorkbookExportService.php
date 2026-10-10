<?php

namespace App\Services\Exports;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\Customers\CustomerLedgerService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class WorkbookExportService
{
    public function __construct(private readonly CustomerLedgerService $customerLedger) {}

    public function customer(Customer $customer, ?string $from = null, ?string $to = null): string
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $period = $from || $to ? ($from ?: 'Beginning').' to '.($to ?: 'Today') : 'All time';
        $this->sheet($book, 'Summary', ['Field', 'Value'], [
            ['Export period', $period], ['Customer code', $customer->customer_code], ['Name', $customer->name],
            ['Primary phone', $customer->primary_phone], ['Email', $customer->email], ['Company', $customer->company_name],
            ['Tax ID', $customer->tax_id], ['Opening balance', $customer->opening_balance],
            ['Opening type', $customer->opening_balance_type], ['Status', $customer->status],
        ]);

        $invoiceQuery = Invoice::query()->where('customer_id', $customer->id)
            ->whereNotIn('status', ['draft', 'cancelled']);
        $this->dateFilter($invoiceQuery, 'invoice_date', $from, $to);
        $invoices = $invoiceQuery->orderBy('invoice_date')->orderBy('id')->get();
        $this->sheet($book, 'Invoices', ['Number', 'Date', 'Status', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance'],
            $invoices->map(fn ($row) => [$row->invoice_number, $row->invoice_date?->toDateString(), $row->status, $row->subtotal, $row->tax_total, $row->grand_total, $row->amount_paid, $row->balance_due]));

        $items = InvoiceItem::query()->with('invoice')->withSum('returnItems as returned_quantity', 'quantity')
            ->whereIn('invoice_id', $invoices->pluck('id'))->orderBy('invoice_id')->orderBy('display_order')->get();
        $this->sheet($book, 'Purchased Items', ['Invoice', 'Date', 'Item', 'SKU', 'HSN/SAC', 'Quantity Sold', 'Returned', 'Net Sent', 'Rate', 'Tax %', 'Tax Type', 'Tax', 'Line Total'],
            $items->map(function ($item): array {
                $returned = (float) ($item->returned_quantity ?? 0);

                return [$item->invoice->invoice_number, $item->invoice->invoice_date?->toDateString(), $item->description, $item->sku, $item->hsn_sac,
                    $item->quantity, $returned, (float) $item->quantity - $returned, $item->rate, $item->tax_rate,
                    $item->tax_inclusive ? 'Included' : 'Added', $item->tax_amount, $item->line_total];
            }));

        $paymentQuery = Payment::query()->where('customer_id', $customer->id)->where('status', 'confirmed');
        $this->dateFilter($paymentQuery, 'payment_date', $from, $to);
        $payments = $paymentQuery->orderBy('payment_date')->orderBy('id')->get();
        $this->sheet($book, 'Payments', ['Receipt', 'Date', 'Amount', 'Unallocated', 'Reference', 'Status', 'Notes'],
            $payments->map(fn ($row) => [$row->receipt_number, $row->payment_date?->toDateString(), $row->amount, $row->unallocated_amount, $row->reference, $row->status, $row->notes]));

        $returnQuery = SalesReturn::query()->where('customer_id', $customer->id)->with('invoice');
        $this->dateFilter($returnQuery, 'return_date', $from, $to);
        $returns = $returnQuery->orderBy('return_date')->orderBy('id')->get();
        $this->sheet($book, 'Returns', ['Return', 'Invoice', 'Date', 'Subtotal', 'Tax', 'Total', 'Reason'],
            $returns->map(fn ($row) => [$row->return_number, $row->invoice?->invoice_number, (string) $row->return_date, $row->subtotal, $row->tax_total, $row->grand_total, $row->reason]));

        $allLines = $this->customerLedger->visibleLines($customer);
        $opening = $this->customerLedger->configuredOpening($customer);
        if ($from) {
            $opening += (float) $allLines
                ->filter(fn (JournalLine $line): bool => $line->journalEntry->entry_date->toDateString() < $from)
                ->sum(fn (JournalLine $line): float => (float) $line->debit - (float) $line->credit);
        }
        $balance = $opening;
        $ledgerRows = collect([[$from ?: 'Beginning', 'OPENING', 'Balance brought forward', 'Opening', '', '', max(0, $balance), max(0, -$balance)]])
            ->concat($allLines
                ->filter(fn (JournalLine $line): bool => (! $from || $line->journalEntry->entry_date->toDateString() >= $from) && (! $to || $line->journalEntry->entry_date->toDateString() <= $to))
                ->map(function (JournalLine $line) use (&$balance): array {
                    $row = $this->customerLedger->present($line, $balance);

                    return [$row['date']->toDateString(), $row['sku'], $row['particulars'], $row['reference'], $row['debit'], $row['credit'], $row['outstanding'], $row['advance']];
                }));
        $this->sheet($book, 'Ledger', ['Date', 'SKU / Type', 'Quantity x Rate = Amount', 'Bill / Receipt', 'Bill Amount (+)', 'Payment / Return (-)', 'Outstanding', 'Advance Payment'], $ledgerRows);
        $this->sheet($book, 'Notes', ['Date', 'Created by', 'Note'], $customer->notesHistory()->with('creator')->oldest()->get()->map(fn ($row) => [$row->created_at->toDateTimeString(), $row->creator?->name, $row->note]));

        return $this->save($book);
    }

    public function business(?string $from = null, ?string $to = null): string
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $this->sheet($book, 'Customers', ['Code', 'Name', 'Phone', 'Email', 'Company', 'Tax ID', 'Opening', 'Status'], Customer::query()->orderBy('id')->cursor()->map(fn ($row) => [$row->customer_code, $row->name, $row->primary_phone, $row->email, $row->company_name, $row->tax_id, $row->opening_balance, $row->status]));
        $this->sheet($book, 'Suppliers', ['Code', 'Name', 'Phone', 'Email', 'Company', 'Tax ID', 'Opening', 'Status'], Supplier::query()->orderBy('id')->cursor()->map(fn ($row) => [$row->supplier_code, $row->name, $row->phone, $row->email, $row->company_name, $row->tax_id, $row->opening_balance, $row->status]));
        $this->sheet($book, 'Products', ['Name', 'SKU', 'Barcode', 'Type', 'Purchase Price', 'Sale Price', 'HSN/SAC', 'Tracked', 'Status'], Product::query()->orderBy('id')->cursor()->map(fn ($row) => [$row->name, $row->sku, $row->barcode, $row->type, $row->purchase_price, $row->sale_price, $row->hsn_sac, $row->track_inventory ? 'Yes' : 'No', $row->status]));
        $this->sheet($book, 'Stock', ['Product', 'SKU', 'Location', 'Quantity', 'Average Cost', 'Value'], StockLevel::query()->with(['product', 'location'])->orderBy('id')->cursor()->map(fn ($row) => [$row->product->name, $row->product->sku, $row->location->name, $row->quantity, $row->average_cost, (float) $row->quantity * (float) $row->average_cost]));

        $invoiceQuery = Invoice::query()->whereNotIn('status', ['draft', 'cancelled']);
        $this->dateFilter($invoiceQuery, 'invoice_date', $from, $to);
        $invoices = $invoiceQuery->orderBy('invoice_date')->orderBy('id')->get();
        $this->sheet($book, 'Invoices', ['Number', 'Date', 'Customer', 'Phone', 'Status', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance'], $invoices->map(fn ($row) => [$row->invoice_number, $row->invoice_date?->toDateString(), $row->customer_name, $row->customer_phone, $row->status, $row->subtotal, $row->tax_total, $row->grand_total, $row->amount_paid, $row->balance_due]));
        $salesItems = InvoiceItem::query()->with('invoice')->withSum('returnItems as returned_quantity', 'quantity')->whereIn('invoice_id', $invoices->pluck('id'))->orderBy('invoice_id')->orderBy('display_order')->get();
        $this->sheet($book, 'Sales Items', ['Invoice', 'Date', 'Customer', 'Phone', 'Item', 'SKU', 'Quantity Sold', 'Returned', 'Net Sent', 'Rate', 'Tax %', 'Tax Type', 'Tax', 'Line Total'], $salesItems->map(function ($item): array {
            $returned = (float) ($item->returned_quantity ?? 0);

            return [$item->invoice->invoice_number, $item->invoice->invoice_date?->toDateString(), $item->invoice->customer_name, $item->invoice->customer_phone, $item->description, $item->sku, $item->quantity, $returned, (float) $item->quantity - $returned, $item->rate, $item->tax_rate, $item->tax_inclusive ? 'Included' : 'Added', $item->tax_amount, $item->line_total];
        }));

        $purchaseQuery = Purchase::query()->whereNotIn('status', ['draft', 'cancelled']);
        $this->dateFilter($purchaseQuery, 'purchase_date', $from, $to);
        $purchases = $purchaseQuery->orderBy('purchase_date')->orderBy('id')->get();
        $this->sheet($book, 'Purchases', ['Number', 'Supplier Invoice', 'Date', 'Supplier', 'Status', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance'], $purchases->map(fn ($row) => [$row->purchase_number, $row->supplier_invoice_number, $row->purchase_date?->toDateString(), $row->supplier_name, $row->status, $row->subtotal, $row->tax_total, $row->grand_total, $row->amount_paid, $row->balance_due]));
        $purchaseItems = PurchaseItem::query()->with('purchase')->whereIn('purchase_id', $purchases->pluck('id'))->orderBy('purchase_id')->orderBy('id')->get();
        $this->sheet($book, 'Purchase Items', ['Purchase', 'Date', 'Supplier', 'Item', 'SKU', 'Quantity', 'Rate', 'Tax %', 'Tax', 'Line Total'], $purchaseItems->map(fn ($item) => [$item->purchase->purchase_number, $item->purchase->purchase_date?->toDateString(), $item->purchase->supplier_name, $item->description, $item->sku, $item->quantity, $item->rate, $item->tax_rate, $item->tax_amount, $item->line_total]));

        $salesReturnQuery = SalesReturn::query()->with(['invoice', 'customer']);
        $this->dateFilter($salesReturnQuery, 'return_date', $from, $to);
        $this->sheet($book, 'Sales Returns', ['Return', 'Date', 'Invoice', 'Customer', 'Subtotal', 'Tax', 'Total', 'Reason', 'Status'], $salesReturnQuery->orderBy('return_date')->orderBy('id')->get()->map(fn ($row) => [$row->return_number, (string) $row->return_date, $row->invoice?->invoice_number, $row->customer?->name, $row->subtotal, $row->tax_total, $row->grand_total, $row->reason, $row->status]));
        $purchaseReturnQuery = PurchaseReturn::query()->with(['purchase', 'supplier']);
        $this->dateFilter($purchaseReturnQuery, 'return_date', $from, $to);
        $this->sheet($book, 'Purchase Returns', ['Return', 'Date', 'Purchase', 'Supplier', 'Total', 'Reason', 'Status'], $purchaseReturnQuery->orderBy('return_date')->orderBy('id')->get()->map(fn ($row) => [$row->return_number, $row->return_date?->toDateString(), $row->purchase?->purchase_number, $row->supplier?->name, $row->grand_total, $row->reason, $row->status]));

        $paymentQuery = Payment::query()->where('status', 'confirmed');
        $this->dateFilter($paymentQuery, 'payment_date', $from, $to);
        $this->sheet($book, 'Payments', ['Number', 'Type', 'Date', 'Customer ID', 'Supplier ID', 'Amount', 'Unallocated', 'Reference', 'Status'], $paymentQuery->orderBy('payment_date')->orderBy('id')->get()->map(fn ($row) => [$row->receipt_number, $row->type, $row->payment_date?->toDateString(), $row->customer_id, $row->supplier_id, $row->amount, $row->unallocated_amount, $row->reference, $row->status]));

        $journalQuery = JournalEntry::query()->withoutDeletedPayments();
        $this->dateFilter($journalQuery, 'entry_date', $from, $to);
        $journals = $journalQuery->orderBy('entry_date')->orderBy('id')->get();
        $this->sheet($book, 'Journals', ['Entry', 'Date', 'Type', 'Reference', 'Description', 'Status'], $journals->map(fn ($row) => [$row->entry_number, $row->entry_date?->toDateString(), $row->posting_type, $row->reference, $row->description, $row->status]));
        $journalLines = JournalLine::query()->with(['journalEntry', 'account', 'customer', 'supplier'])->whereIn('journal_entry_id', $journals->pluck('id'))->orderBy('journal_entry_id')->orderBy('id')->get();
        $this->sheet($book, 'Ledger Lines', ['Date', 'Voucher', 'Account', 'Customer', 'Supplier', 'Debit', 'Credit', 'Description'], $journalLines->map(fn ($row) => [$row->journalEntry->entry_date?->toDateString(), $row->journalEntry->entry_number, $row->account?->name, $row->customer?->name, $row->supplier?->name, $row->debit, $row->credit, $row->description]));

        return $this->save($book);
    }

    private function dateFilter($query, string $column, ?string $from, ?string $to): void
    {
        if ($from) {
            $query->whereDate($column, '>=', $from);
        }
        if ($to) {
            $query->whereDate($column, '<=', $to);
        }
    }

    private function sheet(Spreadsheet $book, string $title, array $headers, iterable $rows): void
    {
        $sheet = new Worksheet($book, $title);
        $book->addSheet($sheet);
        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
        $rowNumber = 2;
        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                if (is_numeric($value) && ! preg_match('/^0\d+/', (string) $value)) {
                    $sheet->setCellValueExplicit([$index + 1, $rowNumber], (float) $value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle([$index + 1, $rowNumber])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                } else {
                    $sheet->setCellValueExplicit([$index + 1, $rowNumber], (string) ($value ?? ''), DataType::TYPE_STRING);
                }
            }
            $rowNumber++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$sheet->getHighestColumn().'1');
        foreach (range(1, count($headers)) as $index) {
            $sheet->getColumnDimensionByColumn($index)->setAutoSize(true);
        }
    }

    private function save(Spreadsheet $book): string
    {
        $base = tempnam(sys_get_temp_dir(), 'erp-export-');
        if ($base === false) {
            throw new \RuntimeException('Unable to create export file.');
        }
        unlink($base);
        $path = $base.'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
