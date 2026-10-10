<?php

namespace App\Services\Sales;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\StockLocation;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use App\Services\Inventory\InventoryService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesReturnService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly InventoryService $inventory,
        private readonly JournalService $journals,
        private readonly AccountResolver $accounts,
    ) {}

    /** @param list<array{invoice_item_id:int,quantity:string|int|float}> $items */
    public function create(Invoice $invoice, array $items, string $date, string $reason, int $userId): SalesReturn
    {
        return DB::transaction(function () use ($invoice, $items, $date, $reason, $userId): SalesReturn {
            $invoice = Invoice::query()->with('items.product')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, ['confirmed', 'partially_paid', 'paid', 'overdue', 'partially_returned'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Returns require a confirmed invoice.']);
            }
            $subtotal = BigDecimal::zero()->toScale(2);
            $taxTotal = BigDecimal::zero()->toScale(2);
            $grand = BigDecimal::zero()->toScale(2);
            $costTotal = BigDecimal::zero()->toScale(2);
            $prepared = [];
            foreach ($items as $index => $input) {
                $quantity = BigDecimal::of($input['quantity'] ?? 0)->toScale(4, RoundingMode::HalfUp);
                if (! $quantity->isPositive()) {
                    continue;
                }
                $item = $invoice->items->firstWhere('id', (int) $input['invoice_item_id']);
                if (! $item) {
                    throw ValidationException::withMessages(["items.{$index}" => 'Item does not belong to this invoice.']);
                }
                $alreadyReturned = BigDecimal::of(SalesReturnItem::query()->where('invoice_item_id', $item->id)->sum('quantity'))->toScale(4);
                if ($alreadyReturned->plus($quantity)->isGreaterThan($item->quantity)) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => "Return exceeds sold quantity for {$item->description}."]);
                }
                $ratio = $quantity->dividedBy($item->quantity, 8, RoundingMode::HalfUp);
                $lineGrand = BigDecimal::of($item->line_total)->multipliedBy($ratio)->toScale(2, RoundingMode::HalfUp);
                $lineTax = BigDecimal::of($item->tax_amount)->multipliedBy($ratio)->toScale(2, RoundingMode::HalfUp);
                $lineSubtotal = $lineGrand->minus($lineTax)->toScale(2);
                $lineCost = BigDecimal::of($item->cost_snapshot)->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
                $prepared[] = compact('item', 'quantity', 'lineGrand', 'lineTax', 'lineSubtotal', 'lineCost');
                $subtotal = $subtotal->plus($lineSubtotal);
                $taxTotal = $taxTotal->plus($lineTax);
                $grand = $grand->plus($lineGrand);
                $costTotal = $costTotal->plus($lineCost);
            }
            if ($prepared === []) {
                throw ValidationException::withMessages(['items' => 'Enter a return quantity for at least one item.']);
            }

            $return = SalesReturn::query()->create([
                'return_number' => $this->sequences->next('sales_return', $invoice->financial_year_id, 'SR-', 6),
                'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'return_date' => $date,
                'subtotal' => (string) $subtotal, 'tax_total' => (string) $taxTotal, 'grand_total' => (string) $grand,
                'status' => 'confirmed', 'reason' => $reason, 'created_by' => $userId,
            ]);
            foreach ($prepared as $row) {
                $item = $row['item'];
                $return->items()->create([
                    'invoice_item_id' => $item->id, 'product_id' => $item->product_id,
                    'description' => $item->description, 'quantity' => (string) $row['quantity'],
                    'rate' => $item->rate, 'tax_amount' => (string) $row['lineTax'],
                    'line_total' => (string) $row['lineGrand'], 'cost_snapshot' => $item->cost_snapshot,
                ]);
                if ($item->product?->track_inventory && $item->stock_location_id) {
                    $this->inventory->move(
                        $item->product, StockLocation::query()->findOrFail($item->stock_location_id),
                        'SALE_RETURN', (string) $row['quantity'], $item->cost_snapshot,
                        "Return {$return->return_number}", $userId, $return, $return->return_number,
                    );
                }
            }
            CreditNote::query()->create([
                'credit_note_number' => $this->sequences->next('credit_note', $invoice->financial_year_id, 'CN-', 6),
                'customer_id' => $invoice->customer_id, 'invoice_id' => $invoice->id,
                'sales_return_id' => $return->id, 'credit_note_date' => $date,
                'amount' => (string) $grand, 'status' => 'confirmed', 'reason' => $reason, 'created_by' => $userId,
            ]);
            $lines = [
                ['account_id' => $this->accounts->role('sales_returns')->id, 'debit' => (string) $subtotal, 'credit' => 0],
                ['account_id' => $this->accounts->role('accounts_receivable')->id, 'customer_id' => $invoice->customer_id, 'credit' => (string) $grand, 'debit' => 0],
            ];
            if ($taxTotal->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('gst_output')->id, 'debit' => (string) $taxTotal, 'credit' => 0];
            }
            if ($costTotal->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('inventory')->id, 'debit' => (string) $costTotal, 'credit' => 0];
                $lines[] = ['account_id' => $this->accounts->role('cogs')->id, 'credit' => (string) $costTotal, 'debit' => 0];
            }
            $this->journals->post($date, $return->return_number, $return, 'primary', 'Sales return '.$return->return_number, $lines, $userId);
            $newBalance = BigDecimal::of($invoice->balance_due)->minus($grand)->toScale(2);
            if ($newBalance->isNegative()) {
                $newBalance = BigDecimal::zero()->toScale(2);
            }
            $totalReturned = BigDecimal::of(SalesReturn::query()->where('invoice_id', $invoice->id)->sum('grand_total'))->toScale(2);
            $invoice->forceFill([
                'balance_due' => (string) $newBalance,
                'status' => $totalReturned->isGreaterThanOrEqualTo($invoice->grand_total) ? 'returned' : 'partially_returned',
            ])->save();

            return $return->load('items');
        }, 5);
    }
}
