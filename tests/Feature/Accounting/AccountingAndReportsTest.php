<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\PeriodLock;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\InventoryService;
use App\Services\Reports\FinancialReportService;
use App\Services\Sales\SalesInvoiceService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AccountingAndReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounting_index_loads_with_aggregate_balances(): void
    {
        [$user] = $this->fixtures();
        Permission::query()->create(['name' => 'accounting.view', 'guard_name' => 'web']);
        $user->givePermissionTo('accounting.view');

        $this->actingAs($user)->get(route('accounting.index'))
            ->assertOk()
            ->assertSee('Customer balances');
    }

    public function test_unbalanced_manual_journal_is_rejected_without_partial_entry(): void
    {
        [$user] = $this->fixtures();
        $cash = Account::query()->where('system_role', 'cash')->firstOrFail();
        $capital = Account::query()->where('system_role', 'owner_capital')->firstOrFail();

        try {
            app(JournalService::class)->post(now()->toDateString(), null, null, 'journal_voucher', 'Bad entry', [
                ['account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $capital->id, 'debit' => 0, 'credit' => 99],
            ], $user->id);
            $this->fail('Expected an unbalanced journal to fail.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('journal_entries', 0);
            $this->assertDatabaseCount('journal_lines', 0);
        }
    }

    public function test_period_lock_rejects_backdated_posting(): void
    {
        [$user, $year] = $this->fixtures();
        PeriodLock::query()->create([
            'financial_year_id' => $year->id, 'locked_through' => now()->endOfMonth()->toDateString(),
            'reason' => 'Month closed', 'locked_by' => $user->id,
        ]);
        $cash = Account::query()->where('system_role', 'cash')->firstOrFail();
        $capital = Account::query()->where('system_role', 'owner_capital')->firstOrFail();

        $this->expectException(ValidationException::class);
        app(JournalService::class)->post(now()->toDateString(), null, null, 'journal_voucher', 'Locked entry', [
            ['account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
            ['account_id' => $capital->id, 'debit' => 0, 'credit' => 100],
        ], $user->id);
    }

    public function test_inventory_valuation_page_renders_non_zero_stock_without_decimal_cast_errors(): void
    {
        [$user] = $this->fixtures();
        Permission::query()->create(['name' => 'reports.view', 'guard_name' => 'web']);
        $user->givePermissionTo('reports.view');
        $location = StockLocation::query()->create([
            'name' => 'Main', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'name' => 'Valuation Product', 'sale_price' => 200, 'purchase_price' => 120,
            'type' => 'product', 'track_inventory' => true, 'status' => 'active', 'created_by' => $user->id,
        ]);
        app(InventoryService::class)->move($product, $location, 'OPENING', 5, 120, 'Opening', $user->id);

        $this->actingAs($user)->get(route('reports.show', 'inventory-valuation'))
            ->assertOk()
            ->assertSee('Valuation Product')
            ->assertSee('600.00');
    }

    public function test_trial_balance_profit_loss_and_balance_sheet_are_mathematically_consistent(): void
    {
        [$user] = $this->fixtures();
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-1', 'name' => 'Report Customer', 'primary_phone' => '9876543210',
            'primary_phone_normalized' => '919876543210', 'status' => 'active', 'created_by' => $user->id,
        ]);
        $location = StockLocation::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Report Product', 'sale_price' => 200, 'purchase_price' => 120,
            'type' => 'product', 'track_inventory' => true, 'status' => 'active', 'created_by' => $user->id,
        ]);
        app(InventoryService::class)->move($product, $location, 'OPENING', 5, 120, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->createDraft([
            'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'stock_location_id' => $location->id, 'quantity' => 1, 'rate' => 200]],
        ], $user->id);
        app(SalesInvoiceService::class)->confirm($invoice, $user->id);

        $reports = app(FinancialReportService::class);
        $trial = $reports->build('trial-balance', now()->startOfYear()->toDateString(), now()->toDateString());
        $profit = $reports->build('profit-loss', now()->startOfYear()->toDateString(), now()->toDateString());
        $balance = $reports->build('balance-sheet', now()->startOfYear()->toDateString(), now()->toDateString());
        $inventory = $reports->build('inventory-valuation', now()->startOfYear()->toDateString(), now()->toDateString());

        $this->assertEquals($trial['totals']['debit'], $trial['totals']['credit']);
        $this->assertEquals(80.0, $profit['totals']['net_profit']);
        $this->assertEqualsWithDelta(0.0, $balance['totals']['difference'], 0.001);
        $this->assertSame('480.00', $inventory['rows']->first()['value']);
        $this->assertSame('480.00', $inventory['totals']['value']);
    }

    private function fixtures(): array
    {
        $user = User::factory()->create();
        $year = FinancialYear::query()->create([
            'name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31',
            'is_current' => true, 'status' => 'open',
        ]);
        $this->seed(AccountingSeeder::class);

        return [$user, $year];
    }
}
