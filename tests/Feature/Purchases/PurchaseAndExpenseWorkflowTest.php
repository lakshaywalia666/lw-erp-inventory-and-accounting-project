<?php

namespace Tests\Feature\Purchases;

use App\Models\ExpenseCategory;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Expenses\ExpenseService;
use App\Services\Payments\PaymentService;
use App\Services\Purchases\PurchaseReturnService;
use App\Services\Purchases\PurchaseService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseAndExpenseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_confirmation_receives_stock_and_posts_balanced_payable(): void
    {
        [$user, $supplier, $product, $location] = $this->fixtures();
        $purchase = app(PurchaseService::class)->createDraft($this->purchaseData($supplier, $product, $location), $user->id);
        $purchase = app(PurchaseService::class)->confirm($purchase, $user->id);

        $this->assertSame('PUR-000001', $purchase->purchase_number);
        $this->assertSame('confirmed', $purchase->status);
        $this->assertSame('590.00', $purchase->grand_total);
        $this->assertSame('5.0000', $product->stockLevels()->firstOrFail()->quantity);
        $this->assertSame('100.000000', $product->stockLevels()->firstOrFail()->average_cost);
        $entry = JournalEntry::query()->where('source_type', $purchase->getMorphClass())->where('source_id', $purchase->id)->firstOrFail();
        $this->assertEquals((float) $entry->lines()->sum('debit'), (float) $entry->lines()->sum('credit'));
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => DB::table('accounts')->where('system_role', 'accounts_payable')->value('id'),
            'supplier_id' => $supplier->id,
            'credit' => 590,
        ]);
    }

    public function test_purchase_cancellation_removes_stock_and_reverses_accounting(): void
    {
        [$user, $supplier, $product, $location] = $this->fixtures();
        $purchase = app(PurchaseService::class)->confirm(
            app(PurchaseService::class)->createDraft($this->purchaseData($supplier, $product, $location), $user->id),
            $user->id,
        );
        $cancelled = app(PurchaseService::class)->cancel($purchase, $user->id, 'Supplier invoice voided');

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame('0.0000', $product->stockLevels()->firstOrFail()->quantity);
        $this->assertDatabaseHas('journal_entries', ['source_id' => $purchase->id, 'posting_type' => 'reversal']);
        $this->assertDatabaseHas('stock_movements', ['source_id' => $purchase->id, 'type' => 'PURCHASE_RETURN']);
    }

    public function test_expense_posts_cash_and_input_tax_then_can_be_reversed(): void
    {
        [$user] = $this->fixtures();
        $category = ExpenseCategory::query()->where('name', 'Rent')->firstOrFail();
        $bankId = DB::table('bank_accounts')->where('is_default', true)->value('id');
        $expense = app(ExpenseService::class)->create([
            'expense_date' => now()->toDateString(), 'expense_category_id' => $category->id,
            'amount' => '1000.00', 'tax_amount' => '180.00', 'bank_account_id' => $bankId,
            'vendor' => 'Landlord', 'description' => 'Office rent',
        ], $user->id);

        $this->assertSame('EXP-000001', $expense->expense_number);
        $entry = JournalEntry::query()->where('source_type', $expense->getMorphClass())->where('source_id', $expense->id)->firstOrFail();
        $this->assertEquals(1180.0, (float) $entry->lines()->sum('debit'));
        $this->assertEquals(1180.0, (float) $entry->lines()->sum('credit'));

        $cancelled = app(ExpenseService::class)->cancel($expense, $user->id, 'Duplicate entry');
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertDatabaseHas('journal_entries', ['source_id' => $expense->id, 'posting_type' => 'reversal']);
    }

    public function test_partial_purchase_return_reduces_stock_and_supplier_payable(): void
    {
        [$user, $supplier, $product, $location] = $this->fixtures();
        $purchase = app(PurchaseService::class)->confirm(app(PurchaseService::class)->createDraft($this->purchaseData($supplier, $product, $location), $user->id), $user->id);
        $return = app(PurchaseReturnService::class)->create($purchase, [[
            'purchase_item_id' => $purchase->items->first()->id, 'quantity' => 2,
        ]], now()->toDateString(), 'Damaged goods', $user->id);

        $this->assertSame('236.00', $return->grand_total);
        $this->assertSame('3.0000', $product->stockLevels()->firstOrFail()->quantity);
        $purchase->refresh();
        $this->assertSame('partially_returned', $purchase->status);
        $this->assertSame('354.00', $purchase->balance_due);
        $entry = JournalEntry::query()->where('source_type', $return->getMorphClass())->where('source_id', $return->id)->firstOrFail();
        $this->assertEquals((float) $entry->lines()->sum('debit'), (float) $entry->lines()->sum('credit'));
    }

    public function test_supplier_payment_allocates_bill_and_records_unallocated_advance(): void
    {
        [$user, $supplier, $product, $location] = $this->fixtures();
        $purchase = app(PurchaseService::class)->confirm(app(PurchaseService::class)->createDraft($this->purchaseData($supplier, $product, $location), $user->id), $user->id);
        $payment = app(PaymentService::class)->paySupplier([
            'supplier_id' => $supplier->id, 'payment_date' => now()->toDateString(), 'amount' => 550,
            'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id'),
            'bank_account_id' => DB::table('bank_accounts')->where('is_default', true)->value('id'),
        ], [['purchase_id' => $purchase->id, 'amount' => 500]], $user->id);

        $this->assertSame('50.00', $payment->unallocated_amount);
        $purchase->refresh();
        $this->assertSame('partially_paid', $purchase->status);
        $this->assertSame('90.00', $purchase->balance_due);
        $entry = JournalEntry::query()->where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)->firstOrFail();
        $this->assertEquals(550.0, (float) $entry->lines()->sum('debit'));
        $this->assertEquals(550.0, (float) $entry->lines()->sum('credit'));
        $bankAccountId = DB::table('bank_accounts')->where('id', $payment->bank_account_id)->value('account_id');
        $this->assertNull($entry->lines()->where('account_id', $bankAccountId)->value('supplier_id'));
        $this->assertEquals(550.0, (float) $entry->lines()->where('supplier_id', $supplier->id)->sum('debit'));
    }

    private function fixtures(): array
    {
        $user = User::factory()->create();
        FinancialYear::query()->create([
            'name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31',
            'is_current' => true, 'status' => 'open',
        ]);
        $this->seed(AccountingSeeder::class);
        $supplier = Supplier::query()->create([
            'supplier_code' => 'SUP-0001', 'name' => 'Test Supplier', 'phone' => '9876543210',
            'phone_normalized' => '919876543210', 'status' => 'active', 'created_by' => $user->id,
        ]);
        $tax = TaxRate::query()->create(['name' => 'GST 18%', 'rate' => 18, 'is_active' => true]);
        $location = StockLocation::query()->create(['name' => 'Main Store', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Purchased item', 'sku' => 'BUY-1', 'purchase_price' => 100, 'sale_price' => 150,
            'tax_rate_id' => $tax->id, 'type' => 'product', 'track_inventory' => true,
            'status' => 'active', 'created_by' => $user->id,
        ]);

        return [$user, $supplier, $product, $location];
    }

    private function purchaseData(Supplier $supplier, Product $product, StockLocation $location): array
    {
        return [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'supplier_invoice_number' => 'V-001', 'additional_charge' => 0, 'round_off' => 0,
            'items' => [[
                'product_id' => $product->id, 'stock_location_id' => $location->id,
                'description' => 'Purchased item', 'quantity' => 5, 'rate' => 100, 'discount_amount' => 0,
            ]],
        ];
    }
}
