<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FullErpScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotation_expense_supplier_and_purchase_modules_have_routes_and_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        foreach (['quotations.index', 'quotations.create', 'quotations.convert', 'expenses.index', 'expenses.create', 'suppliers.index', 'purchases.index'] as $route) {
            $this->assertTrue(Route::has($route), $route);
        }
        foreach (['quotations.view', 'quotations.create', 'quotations.convert', 'expenses.view', 'expenses.create'] as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission]);
        }
    }

    public function test_invoice_form_exposes_full_document_and_amount_controls(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('invoices.create'))
            ->assertOk()
            ->assertSee('Tax %')
            ->assertSee('Tax included')
            ->assertSee('Extra charges')
            ->assertSee('Add charge')
            ->assertSee('Charge for')
            ->assertSee('Due date')
            ->assertSee('Place / state of supply')
            ->assertSee('Billing address')
            ->assertSee('Shipping address')
            ->assertSee('Invoice discount')
            ->assertSee('Shipping charge')
            ->assertSee('Terms and conditions');
    }

    public function test_main_navigation_shows_full_erp_modules(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Customers')
            ->assertSeeText('Suppliers')
            ->assertSeeText('Products')
            ->assertSeeText('Inventory')
            ->assertSeeText('Quotations')
            ->assertSeeText('Sales')
            ->assertSeeText('Purchases')
            ->assertSeeText('Expenses')
            ->assertSeeText('Payments')
            ->assertSeeText('Accounting')
            ->assertSeeText('Reports');
    }

    public function test_owner_can_open_reenabled_quotation_and_expense_pages(): void
    {
        $owner = $this->owner();
        foreach (['quotations.index', 'quotations.create', 'expenses.index', 'expenses.create'] as $route) {
            $this->actingAs($owner)->get(route($route))->assertOk();
        }
    }

    public function test_customer_purchase_history_supports_all_time_and_date_filters(): void
    {
        $owner = $this->owner();
        $customer = $this->customer($owner);

        $this->actingAs($owner)->get(route('customers.purchase-history', $customer))
            ->assertOk()->assertSee('Customer sales &amp; old bills', false)->assertSee('Old bills / invoices')->assertSee('All time');
        $this->actingAs($owner)->get(route('customers.purchase-history', [$customer, 'from' => '2026-01-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('Net quantity sent');
    }

    public function test_required_item_report_and_excel_downloads_are_available(): void
    {
        $owner = $this->owner();
        $customer = $this->customer($owner);

        $this->actingAs($owner)->get(route('reports.show', ['report' => 'customer-item-sales', 'from' => '2026-01-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('Customer Item Sales &amp; Stock Sent', false);
        $this->actingAs($owner)->get(route('customers.complete-export', $customer))
            ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($owner)->get(route('business.complete-export', ['from' => '2026-01-01', 'to' => '2026-12-31']))
            ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function owner(): User
    {
        $role = Role::query()->firstOrCreate(['name' => 'Owner', 'guard_name' => 'web']);
        $owner = User::factory()->create();
        $owner->assignRole($role);

        return $owner;
    }

    private function customer(User $owner): Customer
    {
        return Customer::query()->create([
            'customer_code' => 'CUS-LITE-'.str()->random(6),
            'name' => 'Lite Client',
            'primary_phone' => '9876543210',
            'primary_phone_normalized' => '919876543210',
            'opening_balance' => 0,
            'opening_balance_type' => 'debit',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    }
}
