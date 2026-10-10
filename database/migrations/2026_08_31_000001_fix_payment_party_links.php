<?php

use App\Models\Payment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $customerBankLineIds = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('payments', 'payments.id', '=', 'journal_entries.source_id')
            ->join('bank_accounts', 'bank_accounts.account_id', '=', 'journal_lines.account_id')
            ->where('journal_entries.source_type', Payment::class)
            ->where('payments.type', 'received')
            ->whereNotNull('journal_lines.customer_id')
            ->pluck('journal_lines.id');

        $customerBankLineIds->chunk(500)->each(
            fn ($ids) => DB::table('journal_lines')->whereIn('id', $ids)->update(['customer_id' => null]),
        );

        $supplierBankLineIds = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('payments', 'payments.id', '=', 'journal_entries.source_id')
            ->join('bank_accounts', 'bank_accounts.account_id', '=', 'journal_lines.account_id')
            ->where('journal_entries.source_type', Payment::class)
            ->where('payments.type', 'paid')
            ->whereNotNull('journal_lines.supplier_id')
            ->pluck('journal_lines.id');

        $supplierBankLineIds->chunk(500)->each(
            fn ($ids) => DB::table('journal_lines')->whereIn('id', $ids)->update(['supplier_id' => null]),
        );
    }

    public function down(): void
    {
        // This deliberately does not restore invalid party links to cash/bank lines.
    }
};
