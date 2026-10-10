<?php

namespace Tests\Feature\Inventory;

use App\Models\FinancialYear;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_page_and_low_stock_filter_use_portable_aggregates(): void
    {
        $user = User::factory()->create();
        Permission::query()->create(['name' => 'inventory.view', 'guard_name' => 'web']);
        $user->givePermissionTo('inventory.view');
        $location = StockLocation::query()->create(['name' => 'Main Store', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);
        $low = Product::query()->create([
            'name' => 'Low Stock Item', 'type' => 'product', 'track_inventory' => true,
            'reorder_level' => 5, 'status' => 'active', 'created_by' => $user->id,
        ]);
        $healthy = Product::query()->create([
            'name' => 'Healthy Stock Item', 'type' => 'product', 'track_inventory' => true,
            'reorder_level' => 5, 'status' => 'active', 'created_by' => $user->id,
        ]);
        StockLevel::query()->create(['product_id' => $low->id, 'stock_location_id' => $location->id, 'quantity' => 2, 'average_cost' => 10]);
        StockLevel::query()->create(['product_id' => $healthy->id, 'stock_location_id' => $location->id, 'quantity' => 10, 'average_cost' => 10]);

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Low Stock Item')
            ->assertSee('Healthy Stock Item');

        $this->actingAs($user)->get(route('inventory.index', ['low_stock' => 1]))
            ->assertOk()
            ->assertSee('Low Stock Item')
            ->assertDontSee('Healthy Stock Item');
    }

    public function test_product_creation_records_opening_stock_movement(): void
    {
        $user = User::factory()->create();
        FinancialYear::query()->create(['name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true, 'status' => 'open']);
        $this->seed(AccountingSeeder::class);
        foreach (['products.view', 'products.create'] as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['products.view', 'products.create']);
        $location = StockLocation::query()->create(['name' => 'Main Store', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);

        $this->actingAs($user)->post(route('products.store'), [
            'type' => 'product', 'name' => 'Samsung Monitor', 'sku' => 'MON-004',
            'purchase_price' => '9500.00', 'sale_price' => '12000.00',
            'track_inventory' => '1', 'status' => 'active', 'opening_stock' => '7',
            'opening_location_id' => $location->id, 'opening_unit_cost' => '9500.00',
        ])->assertRedirect();

        $product = Product::query()->firstOrFail();
        $this->assertSame('SAMSUNG-MONITOR', $product->sku);
        $this->assertSame('7.0000', $product->stockLevels()->firstOrFail()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'OPENING', 'quantity_after' => 7,
        ]);
        $movementId = $product->stockMovements()->value('id');
        $this->assertDatabaseHas('journal_entries', ['source_type' => StockMovement::class, 'source_id' => $movementId, 'posting_type' => 'opening']);
    }

    public function test_renaming_a_product_updates_its_sku_with_a_unique_name_based_value(): void
    {
        $user = User::factory()->create();
        foreach (['products.view', 'products.edit'] as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['products.view', 'products.edit']);
        Product::query()->create([
            'name' => 'New Frame', 'sku' => 'NEW-FRAME', 'purchase_price' => 40,
            'sale_price' => 100, 'type' => 'product', 'track_inventory' => false,
            'status' => 'active', 'created_by' => $user->id,
        ]);
        $product = Product::query()->create([
            'name' => 'Old Frame', 'sku' => 'OLD-FRAME', 'purchase_price' => 40,
            'sale_price' => 100, 'type' => 'product', 'track_inventory' => false,
            'status' => 'active', 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->put(route('products.update', $product), [
            'type' => 'product', 'name' => 'New Frame', 'sku' => 'OLD-FRAME',
            'purchase_price' => '40.00', 'sale_price' => '100.00', 'status' => 'active',
        ])->assertRedirect(route('products.show', $product));

        $this->assertSame('New Frame', $product->fresh()->name);
        $this->assertSame('NEW-FRAME-2', $product->fresh()->sku);
    }

    public function test_barcode_lookup_returns_real_product_and_stock(): void
    {
        $user = User::factory()->create();
        Permission::query()->create(['name' => 'products.view', 'guard_name' => 'web']);
        $user->givePermissionTo('products.view');
        $product = Product::query()->create([
            'name' => 'Barcode Item', 'barcode' => '890100000001', 'sale_price' => 250,
            'purchase_price' => 100, 'type' => 'product', 'track_inventory' => true,
            'status' => 'active', 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->getJson(route('products.barcode', ['barcode' => '890100000001']))
            ->assertOk()->assertJsonPath('data.ulid', $product->ulid)->assertJsonPath('data.sale_price', '250.00');
    }
}
