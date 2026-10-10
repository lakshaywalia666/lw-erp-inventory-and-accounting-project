<?php

namespace App\Services\Purchases;

use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\StockLocation;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use App\Services\Inventory\InventoryService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReturnService
{
    public function __construct(private readonly NumberSequenceService $sequences, private readonly InventoryService $inventory, private readonly JournalService $journals, private readonly AccountResolver $accounts) {}

    public function create(Purchase $purchase, array $items, string $date, string $reason, int $userId): PurchaseReturn
    {
        return DB::transaction(function () use ($purchase, $items, $date, $reason, $userId): PurchaseReturn {
            $purchase = Purchase::query()->with('items.product')->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if (! in_array($purchase->status, ['confirmed', 'partially_paid', 'paid', 'partially_returned'], true)) {
                throw ValidationException::withMessages(['purchase' => 'Returns require a confirmed purchase.']);
            }
            $grand = BigDecimal::zero()->toScale(2);
            $tax = BigDecimal::zero()->toScale(2);
            $inventoryCredit = BigDecimal::zero()->toScale(2);
            $serviceCredit = BigDecimal::zero()->toScale(2);
            $prepared = [];
            foreach ($items as $index => $input) {
                $quantity = BigDecimal::of($input['quantity'] ?? 0)->toScale(4, RoundingMode::HalfUp);
                if (! $quantity->isPositive()) {
                    continue;
                }
                $item = $purchase->items->firstWhere('id', (int) $input['purchase_item_id']);
                if (! $item) {
                    throw ValidationException::withMessages(["items.{$index}" => 'Item does not belong to this purchase.']);
                }
                $returned = BigDecimal::of(PurchaseReturnItem::query()->where('purchase_item_id', $item->id)->sum('quantity'))->toScale(4);
                if ($returned->plus($quantity)->isGreaterThan($item->quantity)) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => "Return exceeds purchased quantity for {$item->description}."]);
                }
                $ratio = $quantity->dividedBy($item->quantity, 8, RoundingMode::HalfUp);
                $lineTotal = BigDecimal::of($item->line_total)->multipliedBy($ratio)->toScale(2, RoundingMode::HalfUp);
                $lineTax = BigDecimal::of($item->tax_amount)->multipliedBy($ratio)->toScale(2, RoundingMode::HalfUp);
                $taxable = $lineTotal->minus($lineTax)->toScale(2);
                $prepared[] = compact('item', 'quantity', 'lineTotal', 'lineTax', 'taxable');
                $grand = $grand->plus($lineTotal);
                $tax = $tax->plus($lineTax);
            }
            if ($prepared === []) {
                throw ValidationException::withMessages(['items' => 'Enter a return quantity for at least one item.']);
            }
            $return = PurchaseReturn::query()->create(['return_number' => $this->sequences->next('purchase_return', $purchase->financial_year_id, 'PR-', 6), 'purchase_id' => $purchase->id, 'supplier_id' => $purchase->supplier_id, 'return_date' => $date, 'grand_total' => (string) $grand, 'reason' => $reason, 'status' => 'confirmed', 'created_by' => $userId]);
            foreach ($prepared as $row) {
                $item = $row['item'];
                $return->items()->create(['purchase_item_id' => $item->id, 'product_id' => $item->product_id, 'quantity' => (string) $row['quantity'], 'line_total' => (string) $row['lineTotal']]);
                if ($item->product->track_inventory && $item->product->type === 'product') {
                    $movement = $this->inventory->move($item->product, StockLocation::query()->findOrFail($item->stock_location_id), 'PURCHASE_RETURN', '-'.$row['quantity'], null, "Purchase return {$return->return_number}", $userId, $return, $return->return_number);
                    $inventoryCredit = $inventoryCredit->plus(BigDecimal::of($movement->value_change)->abs());
                } else {
                    $serviceCredit = $serviceCredit->plus($row['taxable']);
                }
            }
            $lines = [['account_id' => $this->accounts->role('accounts_payable')->id, 'supplier_id' => $purchase->supplier_id, 'debit' => (string) $grand, 'credit' => 0]];
            if ($inventoryCredit->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('inventory')->id, 'debit' => 0, 'credit' => (string) $inventoryCredit];
            }
            if ($serviceCredit->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('purchases')->id, 'debit' => 0, 'credit' => (string) $serviceCredit];
            }
            if ($tax->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('gst_input')->id, 'debit' => 0, 'credit' => (string) $tax];
            }
            $difference = $grand->minus($inventoryCredit)->minus($serviceCredit)->minus($tax)->toScale(2);
            if ($difference->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('inventory_adjustment')->id, 'debit' => 0, 'credit' => (string) $difference];
            }
            if ($difference->isNegative()) {
                $lines[] = ['account_id' => $this->accounts->role('inventory_adjustment')->id, 'debit' => (string) $difference->abs(), 'credit' => 0];
            }
            $this->journals->post($date, $return->return_number, $return, 'primary', 'Purchase return '.$return->return_number, $lines, $userId);
            $newBalance = BigDecimal::of($purchase->balance_due)->minus($grand)->toScale(2);
            if ($newBalance->isNegative()) {
                $newBalance = BigDecimal::zero()->toScale(2);
            }
            $fullyReturned = $purchase->items->every(fn ($item) => BigDecimal::of(PurchaseReturnItem::query()->where('purchase_item_id', $item->id)->sum('quantity'))->isGreaterThanOrEqualTo($item->quantity));
            $purchase->forceFill(['balance_due' => (string) $newBalance, 'status' => $fullyReturned ? 'returned' : 'partially_returned'])->save();

            return $return->load('items.product');
        }, 5);
    }
}
