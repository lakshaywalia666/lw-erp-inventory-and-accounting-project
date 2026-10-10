<?php

namespace App\Console\Commands;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class IntegrityCheckCommand extends Command
{
    protected $signature = 'app:integrity-check';

    protected $description = 'Detect accounting, inventory, numbering, and source-link integrity problems without changing data';

    public function handle(): int
    {
        $problems = [];
        $unbalanced = JournalEntry::query()->join('journal_lines', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->groupBy('journal_entries.id', 'journal_entries.entry_number')->select('journal_entries.entry_number')
            ->selectRaw('SUM(debit) debits, SUM(credit) credits')->havingRaw('ABS(SUM(debit)-SUM(credit)) > 0.004')->get();
        foreach ($unbalanced as $entry) {
            $problems[] = "Unbalanced journal {$entry->entry_number}: {$entry->debits} / {$entry->credits}";
        }
        $missingInvoices = Invoice::query()->whereNotIn('status', ['draft', 'cancelled'])->whereDoesntHave('items')->get();
        foreach ($missingInvoices as $invoice) {
            $problems[] = "Invoice {$invoice->invoice_number} has no item snapshots.";
        }
        Invoice::query()->whereNotIn('status', ['draft', 'cancelled'])->get()->each(function ($invoice) use (&$problems): void {
            $posted = JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->where('posting_type', 'primary')->exists();
            if (! $posted) {
                $problems[] = "Invoice {$invoice->invoice_number} has no primary journal.";
            }
        });
        StockLevel::query()->get()->each(function ($level) use (&$problems): void {
            $latest = StockMovement::query()->where('product_id', $level->product_id)->where('stock_location_id', $level->stock_location_id)->latest('id')->first();
            if ($latest && abs((float) $latest->quantity_after - (float) $level->quantity) > 0.00005) {
                $problems[] = "Stock level {$level->id} differs from its movement ledger.";
            }
        });
        foreach (['invoices' => 'invoice_number', 'purchases' => 'purchase_number', 'payments' => 'receipt_number', 'journal_entries' => 'entry_number'] as $table => $column) {
            $duplicates = DB::table($table)->whereNotNull($column)->select($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->pluck($column);
            foreach ($duplicates as $number) {
                $problems[] = "Duplicate {$table} number: {$number}";
            }
        }
        $demoRecords = [
            'demo settings marker' => BusinessSetting::query()->where('key', 'demo_data_seed_version')->count(),
            'demo customers' => Customer::query()->where('customer_code', 'like', 'DEMO-CUST-%')->count(),
            'demo suppliers' => Supplier::query()->where('supplier_code', 'like', 'DEMO-SUP-%')->count(),
            'demo products' => Product::query()->where('sku', 'like', 'DEMO-PROD-%')->count(),
        ];
        foreach ($demoRecords as $label => $count) {
            if ($count > 0) {
                $problems[] = "Found {$count} {$label}; owner handoff requires a clean production database.";
            }
        }
        if ($problems === []) {
            $this->info('Integrity check passed: no demo records were found, journals balance, invoice postings exist, stock ledgers match, and document numbers are unique.');

            return self::SUCCESS;
        }
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        $this->error(count($problems).' integrity problem(s) detected. No data was changed.');

        return self::FAILURE;
    }
}
