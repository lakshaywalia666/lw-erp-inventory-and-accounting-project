<?php

namespace App\Services\Purchases;

use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use App\Services\Inventory\InventoryService;
use App\Services\Money\MoneyCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly MoneyCalculator $calculator,
        private readonly JournalService $journals,
        private readonly NumberSequenceService $sequences,
        private readonly InventoryService $inventory,
        private readonly AccountResolver $accounts,
    ) {}

    public function createDraft(array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId): Purchase {
            $supplier = Supplier::query()->whereKey($data['supplier_id'])->firstOrFail();
            $year = $this->journals->openFinancialYear($data['purchase_date']);
            $inputs = [];
            $products = [];
            foreach ($data['items'] as $item) {
                $product = Product::query()->with('taxRate')->whereKey($item['product_id'])->firstOrFail();
                $tax = $product->taxRate;
                $inputs[] = [
                    'product_id' => $product->id, 'description' => $item['description'] ?? $product->name,
                    'quantity' => $item['quantity'], 'rate' => $item['rate'],
                    'discount_type' => ($item['discount_amount'] ?? 0) > 0 ? 'flat' : null,
                    'discount_value' => $item['discount_amount'] ?? 0,
                    'tax_rate' => $tax?->rate ?? 0, 'tax_inclusive' => false,
                ];
                $products[] = [$product, $item['stock_location_id']];
            }
            $totals = $this->calculator->invoice(
                $inputs, null, 0, 0, $data['additional_charge'] ?? 0, $data['round_off'] ?? 0, 'standard',
            );
            $purchase = Purchase::query()->create([
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'purchase_date' => $data['purchase_date'], 'due_date' => $data['due_date'] ?? null,
                'financial_year_id' => $year->id, 'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name, 'supplier_tax_id' => $supplier->tax_id,
                'supplier_address' => collect([$supplier->address_line_1, $supplier->address_line_2, $supplier->city, $supplier->state, $supplier->postal_code, $supplier->country])->filter()->join("\n"),
                'status' => 'draft', 'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['item_discount'], 'tax_total' => $totals['tax_total'],
                'additional_charge' => $totals['additional_charge'], 'round_off' => $totals['round_off'],
                'grand_total' => $totals['grand_total'], 'amount_paid' => 0,
                'balance_due' => $totals['grand_total'], 'notes' => $data['notes'] ?? null,
                'created_by' => $userId, 'updated_by' => $userId,
            ]);
            foreach ($totals['items'] as $index => $item) {
                [$product, $locationId] = $products[$index];
                $purchase->items()->create([
                    'product_id' => $product->id, 'stock_location_id' => $locationId,
                    'description' => $item['description'], 'sku' => $product->sku, 'hsn_sac' => $product->hsn_sac,
                    'quantity' => $item['quantity'], 'rate' => $item['rate'],
                    'discount_amount' => $item['discount_amount'], 'taxable_amount' => $item['taxable_amount'],
                    'tax_rate' => $item['tax_rate'], 'tax_amount' => $item['tax_amount'], 'line_total' => $item['line_total'],
                ]);
            }

            return $purchase->load('items.product');
        }, 5);
    }

    public function updateDraft(Purchase $purchase, array $data, int $userId): Purchase
    {
        if ($purchase->status !== 'draft') {
            throw ValidationException::withMessages(['purchase' => 'Only draft purchases can be edited.']);
        }

        return DB::transaction(function () use ($purchase, $data, $userId): Purchase {
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $replacement = $this->createDraft($data, $userId);
            $locked->items()->delete();
            foreach ($replacement->items as $item) {
                $attributes = Arr::except($item->getAttributes(), ['id', 'purchase_id', 'created_at', 'updated_at']);
                $locked->items()->create($attributes);
            }
            $locked->forceFill(Arr::except($replacement->getAttributes(), ['id', 'ulid', 'created_at', 'updated_at']))->save();
            $replacement->items()->delete();
            $replacement->delete();

            return $locked->fresh(['items.product', 'supplier']);
        }, 5);
    }

    public function confirm(Purchase $purchase, int $userId): Purchase
    {
        return DB::transaction(function () use ($purchase, $userId): Purchase {
            $purchase = Purchase::query()->with('items.product')->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($purchase->status !== 'draft') {
                throw ValidationException::withMessages(['purchase' => 'Only a draft purchase can be confirmed.']);
            }
            $number = $this->sequences->next('purchase', $purchase->financial_year_id, 'PUR-', 6);
            $inventoryAmount = BigDecimal::zero()->toScale(2);
            $expenseAmount = BigDecimal::zero()->toScale(2);
            foreach ($purchase->items as $item) {
                $taxable = BigDecimal::of($item->taxable_amount)->toScale(2);
                if ($item->product->track_inventory && $item->product->type === 'product') {
                    $unitCost = $taxable->dividedBy($item->quantity, 6, RoundingMode::HalfUp);
                    $this->inventory->move(
                        $item->product, StockLocation::query()->findOrFail($item->stock_location_id),
                        'PURCHASE', $item->quantity, (string) $unitCost,
                        "Purchase {$number}", $userId, $purchase, $number,
                    );
                    $inventoryAmount = $inventoryAmount->plus($taxable);
                } else {
                    $expenseAmount = $expenseAmount->plus($taxable);
                }
            }
            $charge = BigDecimal::of($purchase->additional_charge)->toScale(2);
            $tax = BigDecimal::of($purchase->tax_total)->toScale(2);
            $round = BigDecimal::of($purchase->round_off)->toScale(2);
            $grand = BigDecimal::of($purchase->grand_total)->toScale(2);
            $lines = [];
            if ($inventoryAmount->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('inventory')->id, 'debit' => (string) $inventoryAmount, 'credit' => 0];
            }
            if ($expenseAmount->plus($charge)->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('purchases')->id, 'debit' => (string) $expenseAmount->plus($charge), 'credit' => 0];
            }
            if ($tax->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('gst_input')->id, 'debit' => (string) $tax, 'credit' => 0];
            }
            if ($round->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('round_off')->id, 'debit' => (string) $round, 'credit' => 0];
            }
            if ($round->isNegative()) {
                $lines[] = ['account_id' => $this->accounts->role('round_off')->id, 'credit' => (string) $round->abs(), 'debit' => 0];
            }
            $lines[] = ['account_id' => $this->accounts->role('accounts_payable')->id, 'supplier_id' => $purchase->supplier_id, 'credit' => (string) $grand, 'debit' => 0];
            $this->journals->post($purchase->purchase_date->toDateString(), $number, $purchase, 'primary', "Purchase {$number} — {$purchase->supplier_name}", $lines, $userId);
            $purchase->forceFill([
                'purchase_number' => $number, 'status' => 'confirmed', 'confirmed_at' => now(),
                'confirmed_by' => $userId, 'updated_by' => $userId,
            ])->save();

            return $purchase->fresh(['items.product', 'supplier']);
        }, 5);
    }

    public function cancel(Purchase $purchase, int $userId, string $reason): Purchase
    {
        return DB::transaction(function () use ($purchase, $userId, $reason): Purchase {
            $purchase = Purchase::query()->with('items.product')->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($purchase->status !== 'confirmed' || (float) $purchase->amount_paid > 0) {
                throw ValidationException::withMessages(['purchase' => 'Only an unpaid confirmed purchase can be cancelled.']);
            }
            $actualInventoryReduction = BigDecimal::zero()->toScale(2);
            $originalInventoryValue = BigDecimal::zero()->toScale(2);
            foreach ($purchase->items as $item) {
                if (! $item->product->track_inventory || $item->product->type !== 'product') {
                    continue;
                }
                $movement = $this->inventory->move(
                    $item->product, StockLocation::query()->findOrFail($item->stock_location_id),
                    'PURCHASE_RETURN', '-'.$item->quantity, null,
                    "Cancellation of {$purchase->purchase_number}", $userId, $purchase, $purchase->purchase_number,
                );
                $actualInventoryReduction = $actualInventoryReduction->plus(BigDecimal::of($movement->value_change)->abs());
                $originalInventoryValue = $originalInventoryValue->plus($item->taxable_amount);
            }
            $entry = JournalEntry::query()->where('source_type', $purchase->getMorphClass())
                ->where('source_id', $purchase->id)->where('posting_type', 'primary')->firstOrFail();
            $this->journals->reverse($entry, now()->toDateString(), $userId, $reason, $purchase);

            $difference = $actualInventoryReduction->minus($originalInventoryValue)->toScale(2, RoundingMode::HalfUp);
            if (! $difference->isZero()) {
                $inventory = $this->accounts->role('inventory')->id;
                $adjustment = $this->accounts->role('inventory_adjustment')->id;
                $lines = $difference->isPositive()
                    ? [['account_id' => $adjustment, 'debit' => (string) $difference, 'credit' => 0], ['account_id' => $inventory, 'debit' => 0, 'credit' => (string) $difference]]
                    : [['account_id' => $inventory, 'debit' => (string) $difference->abs(), 'credit' => 0], ['account_id' => $adjustment, 'debit' => 0, 'credit' => (string) $difference->abs()]];
                $this->journals->post(now()->toDateString(), 'ADJ-'.$purchase->purchase_number, $purchase, 'cancellation_adjustment', 'Inventory valuation adjustment on purchase cancellation', $lines, $userId);
            }
            $purchase->forceFill([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $userId,
                'cancellation_reason' => $reason, 'balance_due' => 0, 'updated_by' => $userId,
            ])->save();

            return $purchase->fresh();
        }, 5);
    }
}
