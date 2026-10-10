<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\PeriodLock;
use App\Models\Supplier;
use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerLedgerService;
use App\Services\Exports\CustomerLedgerExportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AccountingController extends Controller
{
    public function index(CustomerLedgerService $ledger): View
    {
        $customerRows = Customer::query()->whereNull('merged_into_id')->orderBy('name')->get()
            ->map(fn (Customer $customer): array => [
                'customer' => $customer,
                'balance' => $ledger->balance($customer),
            ]);
        $totalDue = (float) $customerRows->sum(fn (array $row): float => max(0, $row['balance']));
        $totalCredit = (float) $customerRows->sum(fn (array $row): float => abs(min(0, $row['balance'])));

        return view('accounting.index', compact('customerRows', 'totalDue', 'totalCredit'));
    }

    public function storeAccount(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.settings'), 403);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:accounts,code'], 'name' => ['required', 'string', 'max:150', 'unique:accounts,name'],
            'type' => ['required', Rule::in(['asset', 'liability', 'equity', 'income', 'expense'])],
            'subtype' => ['nullable', 'string', 'max:50'], 'parent_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
        ]);
        $account = Account::query()->create([...$validated, 'allow_manual_entries' => true, 'is_active' => true]);
        $audit->log('account.created', $account, new: $account->toArray());

        return back()->with('status', 'Ledger account created.');
    }

    public function updateAccount(Request $request, Account $account, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.settings'), 403);
        $old = $account->toArray();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('accounts')->ignore($account->id)],
            'is_active' => ['required', 'boolean'],
        ]);
        if ($account->system_role && ! $validated['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'System-mapped accounts cannot be disabled.']);
        }
        $account->update($validated);
        $audit->log('account.updated', $account, $old, $account->toArray());

        return back()->with('status', 'Ledger account updated.');
    }

    public function storeBank(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.settings'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'type' => ['required', Rule::in(['cash', 'bank', 'upi', 'petty_cash'])],
            'account_id' => ['required', 'integer', 'exists:accounts,id'], 'bank_name' => ['nullable', 'string', 'max:120'],
            'account_number_last4' => ['nullable', 'digits:4'], 'ifsc' => ['nullable', 'string', 'max:20'], 'upi_id' => ['nullable', 'string', 'max:100'],
        ]);
        $account = Account::query()->whereKey($validated['account_id'])->where('type', 'asset')->firstOrFail();
        $bank = BankAccount::query()->create([...$validated, 'account_id' => $account->id, 'is_default' => false, 'is_active' => true]);
        $audit->log('bank_account.created', $bank, new: $bank->toArray());

        return back()->with('status', 'Cash or bank account created.');
    }

    public function journals(Request $request): View
    {
        [$from, $to] = $this->dates($request);
        $journals = JournalEntry::query()->withoutDeletedPayments()->with('creator')->withSum('lines as total_debit', 'debit')
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->when($request->filled('type'), fn ($query) => $query->where('posting_type', $request->string('type')))
            ->latest('entry_date')->latest('id')->paginate(30)->withQueryString();

        return view('accounting.journals.index', compact('journals', 'from', 'to'));
    }

    public function showJournal(JournalEntry $journal): View
    {
        $journal->load(['source', 'lines.account', 'lines.customer', 'lines.supplier', 'creator', 'financialYear']);
        abort_if(($journal->source instanceof Payment || $journal->source instanceof Invoice)
            && $journal->source->status === 'cancelled', 404);

        return view('accounting.journals.show', compact('journal'));
    }

    public function createVoucher(): View
    {
        return view('accounting.vouchers.form', [
            'accounts' => Account::query()->where('is_active', true)->where('allow_manual_entries', true)->orderBy('code')->get(),
            'customers' => Customer::query()->where('status', 'active')->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function storeVoucher(Request $request, JournalService $journals, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.vouchers'), 403);
        $validated = $request->validate([
            'entry_date' => ['required', 'date'], 'reference' => ['nullable', 'string', 'max:100'],
            'voucher_type' => ['required', Rule::in(['journal_voucher', 'contra_voucher', 'receipt_voucher', 'payment_voucher', 'debit_note', 'credit_note'])],
            'description' => ['required', 'string', 'max:2000'], 'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'], 'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'], 'lines.*.customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'lines.*.supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'], 'lines.*.description' => ['nullable', 'string', 'max:500'],
        ]);
        foreach ($validated['lines'] as $index => $line) {
            $account = Account::query()->findOrFail($line['account_id']);
            if (! $account->allow_manual_entries) {
                throw ValidationException::withMessages(["lines.{$index}.account_id" => 'This control account cannot be posted manually.']);
            }
        }
        $journal = $journals->post($validated['entry_date'], $validated['reference'] ?? null, null, $validated['voucher_type'], $validated['description'], $validated['lines'], $request->user()->id);
        $audit->log('voucher.posted', $journal, new: $journal->toArray());

        return redirect()->route('accounting.journals.show', $journal)->with('status', 'Voucher posted.');
    }

    public function periods(): View
    {
        return view('accounting.periods.index', [
            'years' => FinancialYear::query()->orderByDesc('starts_on')->get(),
            'locks' => PeriodLock::query()->with('financialYear')->latest('locked_through')->get(),
        ]);
    }

    public function storeYear(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.periods'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:financial_years,name'], 'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'], 'is_current' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('is_current')) {
            FinancialYear::query()->update(['is_current' => false]);
        }
        $year = FinancialYear::query()->create([...$validated, 'is_current' => $request->boolean('is_current'), 'status' => 'open']);
        $audit->log('financial_year.created', $year, new: $year->toArray());

        return back()->with('status', 'Financial year created.');
    }

    public function lockPeriod(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('accounting.periods'), 403);
        $validated = $request->validate([
            'financial_year_id' => ['required', 'integer', 'exists:financial_years,id'], 'locked_through' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password'],
        ]);
        $year = FinancialYear::query()->findOrFail($validated['financial_year_id']);
        $date = CarbonImmutable::parse($validated['locked_through']);
        if ($date->lt($year->starts_on) || $date->gt($year->ends_on)) {
            throw ValidationException::withMessages(['locked_through' => 'Lock date must be inside the selected financial year.']);
        }
        $lock = PeriodLock::query()->create([
            'financial_year_id' => $validated['financial_year_id'], 'locked_through' => $validated['locked_through'],
            'reason' => $validated['reason'], 'locked_by' => $request->user()->id,
        ]);
        $audit->log('accounting.period_locked', $lock, new: $lock->toArray());

        return back()->with('status', 'Accounting period locked.');
    }

    public function reopenPeriod(Request $request, PeriodLock $periodLock, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password']]);
        if ($periodLock->reopened_at) {
            throw ValidationException::withMessages(['period' => 'This lock is already reopened.']);
        }
        $periodLock->update(['reopened_at' => now(), 'reopened_by' => $request->user()->id, 'reopen_reason' => $validated['reason']]);
        $audit->log('accounting.period_reopened', $periodLock, metadata: ['reason' => $validated['reason']]);

        return back()->with('status', 'Accounting period reopened.');
    }

    public function customerLedger(Request $request, Customer $customer, CustomerLedgerService $ledger): View
    {
        [$from, $to] = $this->dates($request);
        $statement = $this->customerLedgerStatement($customer, $ledger, $from, $to);

        return view('accounting.ledger', [
            'party' => $customer,
            ...$statement,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function downloadCustomerLedger(
        Request $request,
        Customer $customer,
        CustomerLedgerService $ledger,
        CustomerLedgerExportService $exports,
        AuditLogger $audit,
    ): BinaryFileResponse {
        $format = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]])['format'];
        [$from, $to] = $this->dates($request);
        $statement = $this->customerLedgerStatement($customer, $ledger, $from, $to);
        $path = $format === 'pdf'
            ? $exports->pdf($customer, $statement, $from, $to)
            : $exports->xlsx($customer, $statement, $from, $to);
        $audit->log('customer.ledger_downloaded', $customer, metadata: compact('format', 'from', 'to'));
        $filename = 'ledger-'.Str::slug($customer->customer_code ?: $customer->name).'-'.$from.'-to-'.$to.'.'.$format;

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    /** @return array{rows:Collection<int,array<string,mixed>>,opening:float,balance:float} */
    private function customerLedgerStatement(Customer $customer, CustomerLedgerService $ledger, string $from, string $to): array
    {
        $allLines = $ledger->visibleLines($customer);
        $opening = $ledger->configuredOpening($customer) + (float) $allLines
            ->filter(fn (JournalLine $line): bool => $line->journalEntry->entry_date->toDateString() < $from)
            ->sum(fn (JournalLine $line): float => (float) $line->debit - (float) $line->credit);
        $balance = $opening;
        $rows = $allLines
            ->filter(fn (JournalLine $line): bool => $line->journalEntry->entry_date->toDateString() >= $from && $line->journalEntry->entry_date->toDateString() <= $to)
            ->map(function (JournalLine $line) use ($ledger, &$balance): array {
                return $ledger->present($line, $balance);
            });

        return compact('rows', 'opening', 'balance');
    }

    public function supplierLedger(Request $request, Supplier $supplier): View
    {
        [$from, $to] = $this->dates($request);
        $posted = JournalEntry::query()->where('source_type', $supplier->getMorphClass())->where('source_id', $supplier->id)->where('posting_type', 'opening')->exists();
        $opening = $posted ? 0 : ($supplier->opening_balance_type === 'credit' ? -(float) $supplier->opening_balance : (float) $supplier->opening_balance);

        return $this->ledgerView($request, $supplier, 'supplier_id', $opening, $from, $to);
    }

    private function ledgerView(Request $request, Customer|Supplier $party, string $foreignKey, float $configuredOpening, string $from, string $to): View
    {
        $prior = JournalLine::query()->where($foreignKey, $party->id)->whereHas('journalEntry', fn ($query) => $query->whereDate('entry_date', '<', $from))->selectRaw('COALESCE(SUM(debit-credit),0) value')->value('value');
        $opening = $configuredOpening + (float) $prior;
        $lines = JournalLine::query()->with(['journalEntry', 'account'])->where($foreignKey, $party->id)
            ->whereHas('journalEntry', fn ($query) => $query->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))->get()
            ->sortBy(fn ($line) => $line->journalEntry->entry_date->format('Y-m-d').str_pad((string) $line->id, 12, '0', STR_PAD_LEFT));
        $balance = $opening;
        $rows = $lines->map(function ($line) use (&$balance): array {
            $balance += (float) $line->debit - (float) $line->credit;

            return ['entry' => $line->journalEntry, 'account' => $line->account, 'debit' => $line->debit, 'credit' => $line->credit, 'balance' => $balance];
        });

        return view('accounting.ledger', compact('party', 'rows', 'opening', 'balance', 'from', 'to'));
    }

    /** @return array{string,string} */
    private function dates(Request $request): array
    {
        $year = FinancialYear::query()->where('is_current', true)->first();
        $from = $request->date('from')?->toDateString() ?? $year?->starts_on->toDateString() ?? now()->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'From date must not be after the to date.']);
        }

        return [$from, $to];
    }
}
