<?php

namespace App\Services\Inventory;

use App\Models\FinancialYear;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Services\Documents\NumberSequenceService;
use App\Services\Settings\BusinessSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly BusinessSettings $settings,
        private readonly NumberSequenceService $sequences,
    ) {}

    public function move(
        Product $product,
        StockLocation $location,
        string $type,
        string|int|float $quantityChange,
        string|int|float|null $unitCost,
        string $reason,
        int $userId,
        ?Model $source = null,
        ?string $reference = null,
    ): StockMovement {
        if (! $product->track_inventory || $product->type === 'service') {
            throw ValidationException::withMessages(['product' => 'Inventory movement is not allowed for this product or service.']);
        }

        return DB::transaction(function () use ($product, $location, $type, $quantityChange, $unitCost, $reason, $userId, $source, $reference): StockMovement {
            StockLevel::query()->firstOrCreate(
                ['product_id' => $product->id, 'stock_location_id' => $location->id],
                ['quantity' => 0, 'average_cost' => 0],
            );
            $level = StockLevel::query()->where('product_id', $product->id)
                ->where('stock_location_id', $location->id)->lockForUpdate()->firstOrFail();

            $before = BigDecimal::of($level->quantity)->toScale(4, RoundingMode::HalfUp);
            $change = BigDecimal::of($quantityChange)->toScale(4, RoundingMode::HalfUp);
            if ($change->isZero()) {
                throw ValidationException::withMessages(['quantity' => 'Quantity change must not be zero.']);
            }
            $after = $before->plus($change)->toScale(4, RoundingMode::HalfUp);
            if ($after->isNegative() && ! (bool) $this->settings->get('allow_negative_stock', false)) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient stock for {$product->name} at {$location->name}. Available: {$before}",
                ]);
            }

            $average = BigDecimal::of($level->average_cost)->toScale(6, RoundingMode::HalfUp);
            $movementCost = $unitCost === null ? $average : BigDecimal::of($unitCost)->toScale(6, RoundingMode::HalfUp);
            if ($movementCost->isNegative()) {
                throw ValidationException::withMessages(['unit_cost' => 'Unit cost cannot be negative.']);
            }

            $newAverage = $average;
            if ($change->isPositive() && $after->isPositive()) {
                $oldValue = $before->multipliedBy($average);
                $incomingValue = $change->multipliedBy($movementCost);
                $newAverage = $oldValue->plus($incomingValue)->dividedBy($after, 6, RoundingMode::HalfUp);
            } elseif ($after->isZero()) {
                $newAverage = BigDecimal::zero()->toScale(6);
            }
            $valueChange = $change->multipliedBy($movementCost)->toScale(2, RoundingMode::HalfUp);

            $level->forceFill(['quantity' => (string) $after, 'average_cost' => (string) $newAverage])->save();

            return StockMovement::query()->create([
                'product_id' => $product->id,
                'stock_location_id' => $location->id,
                'type' => $type,
                'quantity_before' => (string) $before,
                'quantity_change' => (string) $change,
                'quantity_after' => (string) $after,
                'unit_cost' => (string) $movementCost,
                'value_change' => (string) $valueChange,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'reference' => $reference,
                'reason' => $reason,
                'user_id' => $userId,
            ]);
        }, 5);
    }

    /** @param list<array{product_id:int, quantity:string|int|float}> $items */
    public function transfer(
        StockLocation $from,
        StockLocation $to,
        array $items,
        string $date,
        string $notes,
        int $userId,
    ): StockTransfer {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_location_id' => 'Source and destination locations must differ.']);
        }
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one transfer item.']);
        }

        return DB::transaction(function () use ($from, $to, $items, $date, $notes, $userId): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'transfer_number' => $this->sequences->next('stock_transfer', FinancialYear::query()->where('is_current', true)->value('id'), 'ST-', 6),
                'transfer_date' => $date,
                'from_location_id' => $from->id,
                'to_location_id' => $to->id,
                'status' => 'confirmed',
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($items as $item) {
                $product = Product::query()->findOrFail($item['product_id']);
                $sourceLevel = StockLevel::query()->where('product_id', $product->id)
                    ->where('stock_location_id', $from->id)->first();
                $cost = $sourceLevel?->average_cost ?? $product->purchase_price;
                $quantity = BigDecimal::of($item['quantity'])->toScale(4, RoundingMode::HalfUp);
                if (! $quantity->isPositive()) {
                    throw ValidationException::withMessages(['items' => 'Transfer quantities must be greater than zero.']);
                }
                $transfer->items()->create(['product_id' => $product->id, 'quantity' => (string) $quantity, 'unit_cost' => $cost]);
                $this->move($product, $from, 'TRANSFER_OUT', (string) $quantity->negated(), $cost, "Transfer to {$to->name}", $userId, $transfer, $transfer->transfer_number);
                $this->move($product, $to, 'TRANSFER_IN', (string) $quantity, $cost, "Transfer from {$from->name}", $userId, $transfer, $transfer->transfer_number);
            }

            return $transfer->load('items');
        }, 5);
    }
}
