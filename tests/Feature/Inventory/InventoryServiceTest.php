<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_weighted_average_cost_and_sale_movement_are_deterministic(): void
    {
        [$user, $product, $location] = $this->fixtures();
        $inventory = app(InventoryService::class);

        $inventory->move($product, $location, 'OPENING', '10', '100', 'Opening', $user->id);
        $inventory->move($product, $location, 'PURCHASE', '10', '200', 'Purchase', $user->id);
        $sale = $inventory->move($product, $location, 'SALE', '-5', null, 'Sale', $user->id);

        $level = $product->stockLevels()->firstOrFail();
        $this->assertSame('15.0000', $level->quantity);
        $this->assertSame('150.000000', $level->average_cost);
        $this->assertSame('-750.00', $sale->value_change);
        $this->assertSame('15.0000', $sale->quantity_after);
    }

    public function test_negative_stock_rejection_leaves_no_partial_movement(): void
    {
        [$user, $product, $location] = $this->fixtures();
        $inventory = app(InventoryService::class);
        $inventory->move($product, $location, 'OPENING', '2', '100', 'Opening', $user->id);

        try {
            $inventory->move($product, $location, 'SALE', '-3', null, 'Oversale', $user->id);
            $this->fail('Expected a stock validation exception.');
        } catch (ValidationException) {
            $this->assertSame('2.0000', $product->stockLevels()->first()->quantity);
            $this->assertSame(1, StockMovement::query()->count());
        }
    }

    public function test_transfer_moves_quantity_and_preserves_total_value(): void
    {
        [$user, $product, $from] = $this->fixtures();
        $to = StockLocation::query()->create(['name' => 'Shop', 'code' => 'SHOP', 'is_active' => true]);
        $inventory = app(InventoryService::class);
        $inventory->move($product, $from, 'OPENING', '10', '125.50', 'Opening', $user->id);

        $transfer = $inventory->transfer($from, $to, [[
            'product_id' => $product->id, 'quantity' => '4',
        ]], now()->toDateString(), 'Restock shop', $user->id);

        $levels = $product->stockLevels()->get()->keyBy('stock_location_id');
        $this->assertSame('6.0000', $levels[$from->id]->quantity);
        $this->assertSame('4.0000', $levels[$to->id]->quantity);
        $this->assertSame('125.500000', $levels[$to->id]->average_cost);
        $this->assertCount(1, $transfer->items);
        $this->assertDatabaseHas('stock_movements', ['type' => 'TRANSFER_OUT', 'source_id' => $transfer->id]);
        $this->assertDatabaseHas('stock_movements', ['type' => 'TRANSFER_IN', 'source_id' => $transfer->id]);
    }

    private function fixtures(): array
    {
        $user = User::factory()->create();
        $location = StockLocation::query()->create(['name' => 'Main Store', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Monitor', 'sku' => 'MON-001', 'type' => 'product',
            'purchase_price' => 100, 'sale_price' => 150, 'track_inventory' => true,
            'status' => 'active', 'created_by' => $user->id,
        ]);

        return [$user, $product, $location];
    }
}
