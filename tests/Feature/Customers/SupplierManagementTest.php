<?php

namespace Tests\Feature\Customers;

use App\Models\FinancialYear;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_create_supplier_with_normalized_phone(): void
    {
        $user = User::factory()->create();
        FinancialYear::query()->create(['name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true, 'status' => 'open']);
        $this->seed(AccountingSeeder::class);
        foreach (['suppliers.view', 'suppliers.create'] as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['suppliers.view', 'suppliers.create']);

        $this->actingAs($user)->post(route('suppliers.store'), [
            'name' => 'Northstar Supplies',
            'phone' => '98111 22334',
            'opening_balance' => '5000.00',
            'opening_balance_type' => 'credit',
            'credit_period_days' => 30,
            'status' => 'active',
            'country' => 'India',
        ])->assertRedirect();

        $supplier = Supplier::query()->firstOrFail();
        $this->assertSame('SUP-000001', $supplier->supplier_code);
        $this->assertSame('919811122334', $supplier->phone_normalized);
        $this->assertSame('5000.00', $supplier->opening_balance);
        $this->assertDatabaseHas('journal_entries', ['source_type' => $supplier->getMorphClass(), 'source_id' => $supplier->id, 'posting_type' => 'opening']);
    }
}
