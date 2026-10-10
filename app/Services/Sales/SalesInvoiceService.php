<?php

namespace App\Services\Sales;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesReturn;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use App\Services\Inventory\InventoryService;
use App\Services\Money\MoneyCalculator;
use App\Services\Settings\BusinessSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesInvoiceService
{
    public function __construct(
        private readonly MoneyCalculator $calculator,
        private readonly BusinessSettings $settings,
        private readonly NumberSequenceService $sequences,
        private readonly InventoryService $inventory,
        private readonly JournalService $journals,
        private readonly AccountResolver $accounts,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, int $userId): Invoice
    {
        return DB::transaction(function () use ($data, $userId): Invoice {
            $customer = Customer::query()->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
            $year = $this->journals->openFinancialYear($data['invoice_date']);
            [$inputItems, $snapshots] = $this->prepareItems($data['items'], $data['tax_mode'] ?? 'standard');
            $charges = $this->prepareCharges($data);
            $chargeTotal = array_reduce(
                $charges,
                fn (BigDecimal $total, array $charge): BigDecimal => $total->plus($charge['amount']),
                BigDecimal::zero()->toScale(2),
            );
            $totals = $this->calculator->invoice(
                $inputItems,
                $data['invoice_discount_type'] ?? null,
                $data['invoice_discount_value'] ?? 0,
                $data['shipping_charge'] ?? 0,
                (string) $chargeTotal,
                $data['round_off'] ?? 0,
                $data['tax_mode'] ?? 'standard',
            );
            if (BigDecimal::of($totals['grand_total'])->isZero()) {
                throw ValidationException::withMessages(['items' => 'Invoice total must be greater than zero.']);
            }

            $invoice = Invoice::query()->create([
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'financial_year_id' => $year->id,
                'customer_id' => $customer->id,
                'status' => 'draft',
                'reference' => $data['reference'] ?? null,
                'salesperson_id' => $data['salesperson_id'] ?? $userId,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->primary_phone,
                'billing_address' => $data['billing_address'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'customer_tax_id' => $customer->tax_id,
                'business_name' => $this->settings->get('business_name'),
                'business_address' => $this->settings->get('business_address'),
                'business_tax_id' => $this->settings->get('tax_id'),
                'business_state' => $this->settings->get('business_state'),
                'supply_state' => $data['supply_state'] ?? null,
                'tax_mode' => $data['tax_mode'] ?? 'standard',
                ...Arr::except($totals, ['items']),
                'invoice_discount_type' => $data['invoice_discount_type'] ?? null,
                'invoice_discount_value' => $data['invoice_discount_value'] ?? 0,
                'amount_paid' => 0,
                'balance_due' => $totals['grand_total'],
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? $this->settings->get('invoice_terms'),
                'pdf_template' => $this->settings->get('invoice_template', 'modern'),
                'pdf_settings' => $this->pdfSettingsSnapshot(),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
            foreach ($totals['items'] as $index => $calculated) {
                $snapshot = $snapshots[$index];
                $invoice->items()->create([
                    ...$calculated,
                    'product_id' => $snapshot['product']->id,
                    'stock_location_id' => $snapshot['stock_location_id'],
                    'description' => $snapshot['description'],
                    'sku' => $snapshot['product']->sku,
                    'hsn_sac' => $snapshot['product']->hsn_sac,
                    'unit_name' => $snapshot['product']->unit?->symbol,
                    'cost_snapshot' => 0,
                    'display_order' => $index,
                ]);
            }
            foreach ($charges as $index => $charge) {
                $invoice->charges()->create([
                    'label' => $charge['label'],
                    'amount' => $charge['amount'],
                    'display_order' => $index,
                ]);
            }

            return $invoice->load(['items', 'charges']);
        }, 5);
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(Invoice $invoice, array $data, int $userId): Invoice
    {
        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages(['invoice' => 'Only draft invoices can be edited.']);
        }

        return DB::transaction(function () use ($invoice, $data, $userId): Invoice {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $replacement = $this->createDraft($data, $userId);
            $locked->items()->delete();
            foreach ($replacement->items as $item) {
                $attributes = $item->getAttributes();
                unset($attributes['id'], $attributes['invoice_id'], $attributes['created_at'], $attributes['updated_at']);
                $locked->items()->create($attributes);
            }
            $locked->charges()->delete();
            foreach ($replacement->charges as $charge) {
                $locked->charges()->create([
                    'label' => $charge->label,
                    'amount' => $charge->amount,
                    'display_order' => $charge->display_order,
                ]);
            }
            $attributes = Arr::except($replacement->getAttributes(), ['id', 'ulid', 'created_at', 'updated_at']);
            $locked->forceFill($attributes)->save();
            $replacement->items()->delete();
            $replacement->charges()->delete();
            $replacement->delete();

            return $locked->fresh(['items', 'charges']);
        }, 5);
    }

    public function confirm(Invoice $invoice, int $userId): Invoice
    {
        return DB::transaction(function () use ($invoice, $userId): Invoice {
            $invoice = Invoice::query()->with('items.product')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => 'Only a draft invoice can be confirmed.']);
            }
            $this->journals->openFinancialYear($invoice->invoice_date->toDateString());
            $number = $this->sequences->next(
                'invoice', $invoice->financial_year_id,
                (string) $this->settings->get('invoice_prefix', 'INV-'),
                (int) $this->settings->get('invoice_padding', 6),
            );
            $totalCost = BigDecimal::zero()->toScale(2);

            foreach ($invoice->items as $item) {
                $product = $item->product;
                if (! $product || ! $product->track_inventory || $product->type === 'service') {
                    continue;
                }
                if (! $item->stock_location_id) {
                    throw ValidationException::withMessages(['items' => "Choose a stock location for {$item->description}."]);
                }
                $location = StockLocation::query()->findOrFail($item->stock_location_id);
                $movement = $this->inventory->move(
                    $product, $location, 'SALE', '-'.$item->quantity, null,
                    "Sale on {$number}", $userId, $invoice, $number,
                );
                $item->forceFill(['cost_snapshot' => $movement->unit_cost])->save();
                $totalCost = $totalCost->plus(
                    BigDecimal::of($item->quantity)->multipliedBy($movement->unit_cost)->toScale(2, RoundingMode::HalfUp),
                );
            }

            $lines = $this->salesJournalLines($invoice, $totalCost);
            $this->journals->post(
                $invoice->invoice_date->toDateString(), $number, $invoice, 'primary',
                "Sales invoice {$number} — {$invoice->customer_name}", $lines, $userId,
            );
            $invoice->forceFill([
                'invoice_number' => $number,
                'status' => BigDecimal::of($invoice->balance_due)->isZero() ? 'paid' : 'confirmed',
                'confirmed_at' => now(),
                'confirmed_by' => $userId,
                'updated_by' => $userId,
            ])->save();
            $invoice->customer()->withTrashed()->update(['last_transaction_at' => now()]);

            return $invoice->fresh(['items.product', 'charges', 'customer']);
        }, 5);
    }

    public function cancel(Invoice $invoice, int $userId, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $userId, $reason): Invoice {
            $invoice = Invoice::query()->with('items.product')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, ['draft', 'confirmed', 'overdue', 'partially_paid', 'paid'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Bills with sales returns cannot be deleted.']);
            }

            if ($invoice->status === 'draft') {
                $invoice->forceFill([
                    'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $userId,
                    'cancellation_reason' => $reason, 'balance_due' => 0, 'updated_by' => $userId,
                ])->save();

                return $invoice->fresh();
            }

            $activeAllocated = $this->moveInvoicePaymentsToAdvance($invoice);
            $recordedPaid = BigDecimal::of($invoice->amount_paid)->toScale(2, RoundingMode::HalfUp);
            if (! $activeAllocated->isEqualTo($recordedPaid)) {
                throw ValidationException::withMessages(['invoice' => 'The bill payment allocations do not match its paid amount. Nothing was deleted.']);
            }

            $entry = JournalEntry::query()->where('source_type', $invoice->getMorphClass())
                ->where('source_id', $invoice->id)->where('posting_type', 'primary')->firstOrFail();
            $this->journals->reverse($entry, now()->toDateString(), $userId, $reason, $invoice);
            foreach ($invoice->items as $item) {
                if ($item->product?->track_inventory && $item->stock_location_id) {
                    $this->inventory->move(
                        $item->product, StockLocation::query()->findOrFail($item->stock_location_id),
                        'SALE_RETURN', $item->quantity, $item->cost_snapshot,
                        "Cancellation of {$invoice->invoice_number}", $userId, $invoice, $invoice->invoice_number,
                    );
                }
            }
            $invoice->forceFill([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $userId,
                'cancellation_reason' => $reason, 'amount_paid' => 0, 'balance_due' => 0, 'updated_by' => $userId,
            ])->save();

            return $invoice->fresh();
        }, 5);
    }

    public function restore(Invoice $invoice, int $userId): Invoice
    {
        return DB::transaction(function () use ($invoice, $userId): Invoice {
            $invoice = Invoice::query()->with('items.product')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'cancelled') {
                throw ValidationException::withMessages(['invoice' => 'Only deleted bills can be restored.']);
            }

            if ($invoice->invoice_number === null) {
                $invoice->forceFill([
                    'status' => 'draft',
                    'balance_due' => $invoice->grand_total,
                    'cancelled_at' => null,
                    'cancelled_by' => null,
                    'cancellation_reason' => null,
                    'updated_by' => $userId,
                ])->save();

                return $invoice->fresh(['items', 'charges', 'customer']);
            }

            $this->journals->openFinancialYear($invoice->invoice_date->toDateString());
            $entry = JournalEntry::query()->where('source_type', $invoice->getMorphClass())
                ->where('source_id', $invoice->id)->where('posting_type', 'primary')->lockForUpdate()->first();
            if (! $entry || $entry->status !== 'reversed' || ! $entry->reversed_entry_id) {
                throw ValidationException::withMessages(['invoice' => 'The deleted bill accounting record cannot be restored safely.']);
            }
            $reversal = JournalEntry::query()->whereKey($entry->reversed_entry_id)
                ->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)
                ->where('posting_type', 'reversal')->lockForUpdate()->first();
            if (! $reversal) {
                throw ValidationException::withMessages(['invoice' => 'The deleted bill reversal record is missing.']);
            }

            foreach ($invoice->items as $item) {
                if ($item->product?->track_inventory && $item->stock_location_id) {
                    $this->inventory->move(
                        $item->product, StockLocation::query()->findOrFail($item->stock_location_id),
                        'SALE', '-'.$item->quantity, $item->cost_snapshot,
                        "Restored sale {$invoice->invoice_number}", $userId, $invoice, $invoice->invoice_number,
                    );
                }
            }

            $entry->forceFill(['status' => 'posted', 'reversed_entry_id' => null])->save();
            $reversal->delete();
            $invoice->forceFill([
                'status' => 'confirmed',
                'amount_paid' => 0,
                'balance_due' => $invoice->grand_total,
                'cancelled_at' => null,
                'cancelled_by' => null,
                'cancellation_reason' => null,
                'updated_by' => $userId,
            ])->save();
            $invoice->customer()->withTrashed()->update(['last_transaction_at' => now()]);

            return $invoice->fresh(['items.product', 'charges', 'customer']);
        }, 5);
    }

    /**
     * Permanently remove a cancelled bill and every accounting/inventory row
     * created for it. This is intentionally separate from cancel(), and is
     * only exposed through the password-protected recycle bin action.
     */
    public function forceDelete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'cancelled') {
                throw ValidationException::withMessages(['invoices' => 'Only deleted bills can be permanently removed.']);
            }

            if (SalesReturn::query()->where('invoice_id', $invoice->id)->exists()
                || CreditNote::query()->where('invoice_id', $invoice->id)->exists()) {
                throw ValidationException::withMessages(['invoices' => "{$invoice->invoice_number} has a return or credit note and cannot be permanently removed."]);
            }
            if (Quotation::query()->where('converted_invoice_id', $invoice->id)->exists()) {
                throw ValidationException::withMessages(['invoices' => "{$invoice->invoice_number} is linked to a quotation and cannot be permanently removed."]);
            }

            PaymentAllocation::query()
                ->where('allocatable_type', $invoice->getMorphClass())
                ->where('allocatable_id', $invoice->id)
                ->delete();

            $entryIds = JournalEntry::query()
                ->where('source_type', $invoice->getMorphClass())
                ->where('source_id', $invoice->id)
                ->pluck('id');
            if ($entryIds->isNotEmpty()) {
                JournalEntry::query()->whereIn('id', $entryIds)->whereNotNull('reversed_entry_id')
                    ->update(['reversed_entry_id' => null]);
                JournalEntry::query()->whereIn('id', $entryIds)->delete();
            }

            StockMovement::query()
                ->where('source_type', $invoice->getMorphClass())
                ->where('source_id', $invoice->id)
                ->delete();

            $invoice->delete();
        }, 5);
    }

    private function moveInvoicePaymentsToAdvance(Invoice $invoice): BigDecimal
    {
        $allocations = PaymentAllocation::query()
            ->where('allocatable_type', $invoice->getMorphClass())
            ->where('allocatable_id', $invoice->id)
            ->lockForUpdate()
            ->get()
            ->groupBy('payment_id');
        $activeAllocated = BigDecimal::zero()->toScale(2);

        foreach ($allocations as $paymentId => $paymentAllocations) {
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
            if (! in_array($payment->status, ['confirmed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['invoice' => "Receipt {$payment->receipt_number} cannot be reclassified safely."]);
            }

            $amount = $paymentAllocations->reduce(
                fn (BigDecimal $total, PaymentAllocation $allocation): BigDecimal => $total->plus($allocation->amount),
                BigDecimal::zero()->toScale(2),
            )->toScale(2, RoundingMode::HalfUp);
            if ($payment->status === 'confirmed') {
                $activeAllocated = $activeAllocated->plus($amount)->toScale(2);
            }

            $this->movePaymentJournalAmountToAdvance($payment, $amount);
            $unallocated = BigDecimal::of($payment->unallocated_amount)->plus($amount)->toScale(2, RoundingMode::HalfUp);
            if ($unallocated->isGreaterThan($payment->amount)) {
                throw ValidationException::withMessages(['invoice' => "Receipt {$payment->receipt_number} would exceed its payment amount. Nothing was deleted."]);
            }
            $payment->forceFill(['unallocated_amount' => (string) $unallocated])->save();
            PaymentAllocation::query()->whereKey($paymentAllocations->pluck('id')->all())->delete();
        }

        return $activeAllocated;
    }

    private function movePaymentJournalAmountToAdvance(Payment $payment, BigDecimal $amount): void
    {
        if ($amount->isZero()) {
            return;
        }

        $entry = JournalEntry::query()
            ->where('source_type', $payment->getMorphClass())
            ->where('source_id', $payment->id)
            ->where('posting_type', 'primary')
            ->lockForUpdate()
            ->firstOrFail();
        $receivableId = $this->accounts->role('accounts_receivable')->id;
        $advanceId = $this->accounts->role('customer_advances')->id;

        $this->moveJournalLineAmount($entry, $payment, $receivableId, $advanceId, 'credit', $amount);

        if ($entry->status === 'reversed' && $entry->reversed_entry_id) {
            $reversal = JournalEntry::query()->whereKey($entry->reversed_entry_id)->lockForUpdate()->firstOrFail();
            $this->moveJournalLineAmount($reversal, $payment, $receivableId, $advanceId, 'debit', $amount);
        } elseif ($entry->status !== 'posted') {
            throw ValidationException::withMessages(['invoice' => "Receipt {$payment->receipt_number} has an invalid accounting state. Nothing was deleted."]);
        }
    }

    private function moveJournalLineAmount(
        JournalEntry $entry,
        Payment $payment,
        int $fromAccountId,
        int $toAccountId,
        string $column,
        BigDecimal $amount,
    ): void {
        $from = $entry->lines()->where('account_id', $fromAccountId)
            ->where('customer_id', $payment->customer_id)->lockForUpdate()->first();
        if (! $from) {
            throw ValidationException::withMessages(['invoice' => "Receipt {$payment->receipt_number} is missing its customer allocation. Nothing was deleted."]);
        }

        $remaining = BigDecimal::of($from->{$column})->minus($amount)->toScale(2, RoundingMode::HalfUp);
        if ($remaining->isNegative()) {
            throw ValidationException::withMessages(['invoice' => "Receipt {$payment->receipt_number} has an invalid allocation amount. Nothing was deleted."]);
        }
        if ($remaining->isZero()) {
            $from->delete();
        } else {
            $from->forceFill([$column => (string) $remaining])->save();
        }

        $target = $entry->lines()->where('account_id', $toAccountId)
            ->where('customer_id', $payment->customer_id)->lockForUpdate()->first();
        if ($target) {
            $target->forceFill([
                $column => (string) BigDecimal::of($target->{$column})->plus($amount)->toScale(2, RoundingMode::HalfUp),
            ])->save();
        } else {
            $entry->lines()->create([
                'account_id' => $toAccountId,
                'customer_id' => $payment->customer_id,
                'debit' => $column === 'debit' ? (string) $amount : 0,
                'credit' => $column === 'credit' ? (string) $amount : 0,
                'description' => "Reclassified after deleting {$payment->receipt_number}'s bill",
            ]);
        }
    }

    private function prepareItems(array $items, string $taxMode = 'standard'): array
    {
        $inputs = [];
        $snapshots = [];
        $defaultLocationId = StockLocation::query()->where('is_active', true)
            ->orderByDesc('is_default')->orderBy('id')->value('id');
        foreach ($items as $item) {
            $product = Product::query()->with(['taxRate', 'unit'])->whereKey($item['product_id'])->where('status', 'active')->firstOrFail();
            $tax = $product->taxRate;
            $taxRate = $taxMode === 'none' ? 0 : ($item['tax_rate'] ?? $tax?->rate ?? 0);
            $description = trim((string) ($item['description'] ?? $product->name)) ?: $product->name;
            $inputs[] = [
                'product_id' => $product->id,
                'description' => $description,
                'quantity' => $item['quantity'],
                'rate' => $item['rate'] ?? $product->sale_price,
                'discount_type' => $item['discount_type'] ?? null,
                'discount_value' => $item['discount_value'] ?? 0,
                'tax_rate' => $taxRate,
                'tax_inclusive' => (bool) ($item['tax_inclusive'] ?? $tax?->is_inclusive ?? false),
                'cgst_rate' => $taxMode === 'intra' ? $taxRate / 2 : 0,
                'sgst_rate' => $taxMode === 'intra' ? $taxRate / 2 : 0,
                'igst_rate' => in_array($taxMode, ['intra', 'none'], true) ? 0 : $taxRate,
            ];
            $locationId = $item['stock_location_id'] ?? $defaultLocationId;
            if ($product->track_inventory && $product->type !== 'service' &&
                ! StockLocation::query()->whereKey($locationId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['items' => 'Choose an active stock location for inventory items.']);
            }
            $snapshots[] = [
                'product' => $product,
                'description' => $description,
                'stock_location_id' => $product->track_inventory && $product->type !== 'service' ? $locationId : null,
            ];
        }

        return [$inputs, $snapshots];
    }

    /** @param array<string, mixed> $data */
    private function prepareCharges(array $data): array
    {
        $charges = [];
        foreach ($data['charges'] ?? [] as $index => $charge) {
            $label = trim((string) ($charge['label'] ?? ''));
            $amount = BigDecimal::of($charge['amount'] ?? 0)->toScale(2, RoundingMode::HalfUp);
            if ($label === '') {
                throw ValidationException::withMessages(["charges.{$index}.label" => 'Write what this charge is for.']);
            }
            if (! $amount->isPositive()) {
                throw ValidationException::withMessages(["charges.{$index}.amount" => 'Charge amount must be greater than zero.']);
            }
            $charges[] = ['label' => $label, 'amount' => (string) $amount];
        }

        // Preserve compatibility with older callers that supplied one unnamed charge.
        $legacyAmount = BigDecimal::of($data['additional_charge'] ?? 0)->toScale(2, RoundingMode::HalfUp);
        if ($charges === [] && $legacyAmount->isPositive()) {
            $charges[] = ['label' => 'Other charge', 'amount' => (string) $legacyAmount];
        }

        return $charges;
    }

    private function salesJournalLines(Invoice $invoice, BigDecimal $totalCost): array
    {
        $lines = [];
        $grand = BigDecimal::of($invoice->grand_total)->toScale(2);
        $revenue = BigDecimal::of($invoice->taxable_amount)->plus($invoice->shipping_charge)->plus($invoice->additional_charge)->toScale(2);
        $tax = BigDecimal::of($invoice->tax_total)->toScale(2);
        $round = BigDecimal::of($invoice->round_off)->toScale(2);
        $lines[] = ['account_id' => $this->accounts->role('accounts_receivable')->id, 'customer_id' => $invoice->customer_id, 'debit' => (string) $grand, 'credit' => 0, 'description' => $invoice->invoice_number];
        if ($revenue->isPositive()) {
            $lines[] = ['account_id' => $this->accounts->role('sales')->id, 'credit' => (string) $revenue, 'debit' => 0];
        }
        if ($tax->isPositive()) {
            $lines[] = ['account_id' => $this->accounts->role('gst_output')->id, 'credit' => (string) $tax, 'debit' => 0];
        }
        if ($round->isPositive()) {
            $lines[] = ['account_id' => $this->accounts->role('round_off')->id, 'credit' => (string) $round, 'debit' => 0];
        }
        if ($round->isNegative()) {
            $lines[] = ['account_id' => $this->accounts->role('round_off')->id, 'debit' => (string) $round->abs(), 'credit' => 0];
        }
        if ($totalCost->isPositive()) {
            $lines[] = ['account_id' => $this->accounts->role('cogs')->id, 'debit' => (string) $totalCost, 'credit' => 0];
            $lines[] = ['account_id' => $this->accounts->role('inventory')->id, 'credit' => (string) $totalCost, 'debit' => 0];
        }

        return $lines;
    }

    private function pdfSettingsSnapshot(): array
    {
        return Arr::only($this->settings->all(), [
            'logo_path', 'signature_path', 'stamp_path', 'upi_qr_path', 'business_phone',
            'business_email', 'business_website', 'bank_information', 'upi_id', 'invoice_footer',
            'currency_symbol', 'currency_code', 'date_format', 'theme_accent',
        ]);
    }
}
