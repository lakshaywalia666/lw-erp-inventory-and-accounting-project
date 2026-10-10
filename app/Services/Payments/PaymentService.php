<?php

namespace App\Services\Payments;

use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Purchase;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly JournalService $journals,
        private readonly AccountResolver $accounts,
    ) {}

    public function receiveAutomatically(array $data, int $userId): Payment
    {
        $remaining = BigDecimal::of($data['amount'])->toScale(2, RoundingMode::HalfUp);
        $allocations = [];

        if ($remaining->isPositive()) {
            $openInvoices = Invoice::query()
                ->where('customer_id', $data['customer_id'])
                ->whereIn('status', ['confirmed', 'partially_paid', 'overdue', 'partially_returned'])
                ->where('balance_due', '>', 0)
                ->orderBy('invoice_date')
                ->orderBy('id')
                ->get(['id', 'balance_due']);

            foreach ($openInvoices as $invoice) {
                if ($remaining->isZero()) {
                    break;
                }
                $balance = BigDecimal::of($invoice->balance_due)->toScale(2, RoundingMode::HalfUp);
                $applied = $remaining->isLessThan($balance) ? $remaining : $balance;
                $allocations[] = ['invoice_id' => $invoice->id, 'amount' => (string) $applied];
                $remaining = $remaining->minus($applied)->toScale(2);
            }
        }

        return $this->receive($data, $allocations, $userId);
    }

    /** @param list<array{invoice_id:int,amount:string|int|float}> $allocations */
    public function receive(array $data, array $allocations, int $userId): Payment
    {
        return DB::transaction(function () use ($data, $allocations, $userId): Payment {
            $year = $this->journals->openFinancialYear($data['payment_date']);
            $amount = BigDecimal::of($data['amount'])->toScale(2, RoundingMode::HalfUp);
            if (! $amount->isPositive()) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }
            $allocated = BigDecimal::zero()->toScale(2);
            $lockedInvoices = [];
            foreach ($allocations as $index => $allocation) {
                $value = BigDecimal::of($allocation['amount'] ?? 0)->toScale(2, RoundingMode::HalfUp);
                if ($value->isZero()) {
                    continue;
                }
                if ($value->isNegative()) {
                    throw ValidationException::withMessages(["allocations.{$index}.amount" => 'Allocation cannot be negative.']);
                }
                $invoice = Invoice::query()->whereKey($allocation['invoice_id'])->lockForUpdate()->firstOrFail();
                if ($invoice->customer_id !== (int) $data['customer_id'] || ! in_array($invoice->status, ['confirmed', 'partially_paid', 'overdue', 'partially_returned'], true)) {
                    throw ValidationException::withMessages(["allocations.{$index}" => 'Invoice is not open for this customer.']);
                }
                if ($value->isGreaterThan($invoice->balance_due)) {
                    throw ValidationException::withMessages(["allocations.{$index}.amount" => "Allocation exceeds {$invoice->invoice_number} balance."]);
                }
                $allocated = $allocated->plus($value);
                $lockedInvoices[] = [$invoice, $value];
            }
            if ($allocated->isGreaterThan($amount)) {
                throw ValidationException::withMessages(['allocations' => 'Allocations exceed the payment amount.']);
            }
            $unallocated = $amount->minus($allocated)->toScale(2);
            $payment = Payment::query()->create([
                'receipt_number' => $this->sequences->next('receipt', $year->id, 'REC-', 6),
                'type' => 'received',
                'payment_date' => $data['payment_date'],
                'customer_id' => $data['customer_id'],
                'amount' => (string) $amount,
                'unallocated_amount' => (string) $unallocated,
                'payment_method_id' => $data['payment_method_id'],
                'bank_account_id' => $data['bank_account_id'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'confirmed',
                'created_by' => $userId,
            ]);
            foreach ($lockedInvoices as [$invoice, $value]) {
                $payment->allocations()->create([
                    'allocatable_type' => $invoice->getMorphClass(),
                    'allocatable_id' => $invoice->id,
                    'amount' => (string) $value,
                ]);
                $paid = BigDecimal::of($invoice->amount_paid)->plus($value)->toScale(2);
                $balance = BigDecimal::of($invoice->grand_total)->minus($paid)->toScale(2);
                $invoice->forceFill([
                    'amount_paid' => (string) $paid,
                    'balance_due' => (string) $balance,
                    'status' => $balance->isZero() ? 'paid' : 'partially_paid',
                ])->save();
            }

            $bank = BankAccount::query()->with('account')->findOrFail($data['bank_account_id']);
            $lines = [[
                'account_id' => $bank->account_id, 'debit' => (string) $amount, 'credit' => 0,
            ]];
            if ($allocated->isPositive()) {
                $lines[] = [
                    'account_id' => $this->accounts->role('accounts_receivable')->id,
                    'customer_id' => $data['customer_id'], 'debit' => 0, 'credit' => (string) $allocated,
                ];
            }
            if ($unallocated->isPositive()) {
                $lines[] = [
                    'account_id' => $this->accounts->role('customer_advances')->id,
                    'customer_id' => $data['customer_id'], 'debit' => 0, 'credit' => (string) $unallocated,
                ];
            }
            $this->journals->post(
                $data['payment_date'], $payment->receipt_number, $payment, 'primary',
                'Customer receipt '.$payment->receipt_number, $lines, $userId,
            );

            return $payment->load(['customer', 'method', 'bankAccount', 'allocations.allocatable']);
        }, 5);
    }

    /** @param list<array{purchase_id:int,amount:string|int|float}> $allocations */
    public function paySupplier(array $data, array $allocations, int $userId): Payment
    {
        return DB::transaction(function () use ($data, $allocations, $userId): Payment {
            $year = $this->journals->openFinancialYear($data['payment_date']);
            $amount = BigDecimal::of($data['amount'])->toScale(2, RoundingMode::HalfUp);
            if (! $amount->isPositive()) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }
            $allocated = BigDecimal::zero()->toScale(2);
            $lockedPurchases = [];
            foreach ($allocations as $index => $allocation) {
                $value = BigDecimal::of($allocation['amount'] ?? 0)->toScale(2, RoundingMode::HalfUp);
                if ($value->isZero()) {
                    continue;
                }
                if ($value->isNegative()) {
                    throw ValidationException::withMessages(["allocations.{$index}.amount" => 'Allocation cannot be negative.']);
                }
                $purchase = Purchase::query()->whereKey($allocation['purchase_id'])->lockForUpdate()->firstOrFail();
                if ($purchase->supplier_id !== (int) $data['supplier_id'] || ! in_array($purchase->status, ['confirmed', 'partially_paid', 'partially_returned'], true)) {
                    throw ValidationException::withMessages(["allocations.{$index}" => 'Purchase is not open for this supplier.']);
                }
                if ($value->isGreaterThan($purchase->balance_due)) {
                    throw ValidationException::withMessages(["allocations.{$index}.amount" => "Allocation exceeds {$purchase->purchase_number} balance."]);
                }
                $allocated = $allocated->plus($value);
                $lockedPurchases[] = [$purchase, $value];
            }
            if ($allocated->isGreaterThan($amount)) {
                throw ValidationException::withMessages(['allocations' => 'Allocations exceed the payment amount.']);
            }
            $unallocated = $amount->minus($allocated)->toScale(2);
            $payment = Payment::query()->create([
                'receipt_number' => $this->sequences->next('supplier_payment', $year->id, 'PAY-', 6),
                'type' => 'paid', 'payment_date' => $data['payment_date'], 'supplier_id' => $data['supplier_id'],
                'amount' => (string) $amount, 'unallocated_amount' => (string) $unallocated,
                'payment_method_id' => $data['payment_method_id'], 'bank_account_id' => $data['bank_account_id'],
                'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
                'status' => 'confirmed', 'created_by' => $userId,
            ]);
            foreach ($lockedPurchases as [$purchase, $value]) {
                $payment->allocations()->create(['allocatable_type' => $purchase->getMorphClass(), 'allocatable_id' => $purchase->id, 'amount' => (string) $value]);
                $paid = BigDecimal::of($purchase->amount_paid)->plus($value)->toScale(2);
                $balance = BigDecimal::of($purchase->grand_total)->minus($paid)->toScale(2);
                $purchase->forceFill(['amount_paid' => (string) $paid, 'balance_due' => (string) $balance, 'status' => $balance->isZero() ? 'paid' : 'partially_paid'])->save();
            }
            $bank = BankAccount::query()->findOrFail($data['bank_account_id']);
            $lines = [['account_id' => $bank->account_id, 'debit' => 0, 'credit' => (string) $amount]];
            if ($allocated->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('accounts_payable')->id, 'supplier_id' => $data['supplier_id'], 'debit' => (string) $allocated, 'credit' => 0];
            }
            if ($unallocated->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('supplier_advances')->id, 'supplier_id' => $data['supplier_id'], 'debit' => (string) $unallocated, 'credit' => 0];
            }
            $this->journals->post($data['payment_date'], $payment->receipt_number, $payment, 'primary', 'Supplier payment '.$payment->receipt_number, $lines, $userId);

            return $payment->load(['supplier', 'method', 'bankAccount', 'allocations.allocatable']);
        }, 5);
    }

    public function cancel(Payment $payment, int $userId, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $userId, $reason): Payment {
            $payment = Payment::query()->with('allocations.allocatable')->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'confirmed') {
                throw ValidationException::withMessages(['payment' => 'Only confirmed payments can be cancelled.']);
            }
            foreach ($payment->allocations as $allocation) {
                if ($allocation->allocatable instanceof Invoice) {
                    $invoice = Invoice::query()->whereKey($allocation->allocatable_id)->lockForUpdate()->firstOrFail();
                    $paid = BigDecimal::of($invoice->amount_paid)->minus($allocation->amount)->toScale(2);
                    $balance = BigDecimal::of($invoice->grand_total)->minus($paid)->toScale(2);
                    $invoice->forceFill([
                        'amount_paid' => (string) $paid, 'balance_due' => (string) $balance,
                        'status' => $paid->isZero() ? 'confirmed' : 'partially_paid',
                    ])->save();
                }
                if ($allocation->allocatable instanceof Purchase) {
                    $purchase = Purchase::query()->whereKey($allocation->allocatable_id)->lockForUpdate()->firstOrFail();
                    $paid = BigDecimal::of($purchase->amount_paid)->minus($allocation->amount)->toScale(2);
                    $balance = BigDecimal::of($purchase->grand_total)->minus($paid)->toScale(2);
                    $purchase->forceFill(['amount_paid' => (string) $paid, 'balance_due' => (string) $balance, 'status' => $paid->isZero() ? 'confirmed' : 'partially_paid'])->save();
                }
            }
            $entry = JournalEntry::query()->where('source_type', $payment->getMorphClass())
                ->where('source_id', $payment->id)->where('posting_type', 'primary')->firstOrFail();
            $this->journals->reverse($entry, now()->toDateString(), $userId, $reason, $payment);
            $payment->forceFill([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $userId,
                'cancellation_reason' => $reason,
            ])->save();

            return $payment->fresh();
        }, 5);
    }

    public function restore(Payment $payment, int $userId): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            $payment = Payment::query()->with('allocations.allocatable')->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'cancelled') {
                throw ValidationException::withMessages(['payment' => 'Only deleted payments can be restored.']);
            }

            $this->journals->openFinancialYear($payment->payment_date->toDateString());

            foreach ($payment->allocations as $allocation) {
                $value = BigDecimal::of($allocation->amount)->toScale(2, RoundingMode::HalfUp);

                if ($allocation->allocatable instanceof Invoice) {
                    $invoice = Invoice::query()->whereKey($allocation->allocatable_id)->lockForUpdate()->firstOrFail();
                    if (in_array($invoice->status, ['draft', 'cancelled', 'returned'], true)) {
                        throw ValidationException::withMessages(['payment' => "{$invoice->invoice_number} is no longer available for this payment."]);
                    }
                    $paid = BigDecimal::of($invoice->amount_paid)->plus($value)->toScale(2);
                    $grand = BigDecimal::of($invoice->grand_total)->toScale(2);
                    if ($paid->isGreaterThan($grand)) {
                        throw ValidationException::withMessages(['payment' => "{$invoice->invoice_number} has since been paid by another receipt. Delete that later receipt before restoring this one."]);
                    }
                    $balance = $grand->minus($paid)->toScale(2);
                    $invoice->forceFill([
                        'amount_paid' => (string) $paid,
                        'balance_due' => (string) $balance,
                        'status' => $balance->isZero() ? 'paid' : ($paid->isZero() ? 'confirmed' : 'partially_paid'),
                    ])->save();
                }

                if ($allocation->allocatable instanceof Purchase) {
                    $purchase = Purchase::query()->whereKey($allocation->allocatable_id)->lockForUpdate()->firstOrFail();
                    if (in_array($purchase->status, ['draft', 'cancelled', 'returned'], true)) {
                        throw ValidationException::withMessages(['payment' => "{$purchase->purchase_number} is no longer available for this payment."]);
                    }
                    $paid = BigDecimal::of($purchase->amount_paid)->plus($value)->toScale(2);
                    $grand = BigDecimal::of($purchase->grand_total)->toScale(2);
                    if ($paid->isGreaterThan($grand)) {
                        throw ValidationException::withMessages(['payment' => "{$purchase->purchase_number} has since been paid by another payment. Delete that later payment before restoring this one."]);
                    }
                    $balance = $grand->minus($paid)->toScale(2);
                    $purchase->forceFill([
                        'amount_paid' => (string) $paid,
                        'balance_due' => (string) $balance,
                        'status' => $balance->isZero() ? 'paid' : ($paid->isZero() ? 'confirmed' : 'partially_paid'),
                    ])->save();
                }
            }

            $entry = JournalEntry::query()->where('source_type', $payment->getMorphClass())
                ->where('source_id', $payment->id)->where('posting_type', 'primary')->lockForUpdate()->firstOrFail();
            if ($entry->status !== 'reversed' || ! $entry->reversed_entry_id) {
                throw ValidationException::withMessages(['payment' => 'The deleted payment accounting record cannot be restored safely.']);
            }
            $reversal = JournalEntry::query()->whereKey($entry->reversed_entry_id)
                ->where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)
                ->where('posting_type', 'reversal')->lockForUpdate()->first();
            if (! $reversal) {
                throw ValidationException::withMessages(['payment' => 'The deleted payment reversal record is missing.']);
            }

            $entry->forceFill(['status' => 'posted', 'reversed_entry_id' => null])->save();
            $reversal->delete();
            $payment->forceFill([
                'status' => 'confirmed',
                'cancelled_at' => null,
                'cancelled_by' => null,
                'cancellation_reason' => null,
            ])->save();

            return $payment->fresh(['customer', 'supplier', 'method', 'bankAccount', 'allocations.allocatable']);
        }, 5);
    }

    /** Permanently remove a cancelled receipt and its reversible accounting rows. */
    public function forceDelete(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'cancelled') {
                throw ValidationException::withMessages(['payments' => 'Only deleted payments can be permanently removed.']);
            }

            $payment->allocations()->delete();

            $entryIds = JournalEntry::query()
                ->where('source_type', $payment->getMorphClass())
                ->where('source_id', $payment->id)
                ->pluck('id');
            if ($entryIds->isNotEmpty()) {
                JournalEntry::query()->whereIn('id', $entryIds)->whereNotNull('reversed_entry_id')
                    ->update(['reversed_entry_id' => null]);
                JournalEntry::query()->whereIn('id', $entryIds)->delete();
            }

            $payment->delete();
        }, 5);
    }
}
