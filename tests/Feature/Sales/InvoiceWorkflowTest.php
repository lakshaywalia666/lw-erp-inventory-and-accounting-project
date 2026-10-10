<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Accounting\AccountResolver;
use App\Services\Customers\CustomerLedgerService;
use App\Services\Inventory\InventoryService;
use App\Services\Payments\PaymentService;
use App\Services\Sales\SalesInvoiceService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_sale_posts_stock_and_balanced_journal_and_preserves_snapshots(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);

        $invoice = app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm($invoice, $user->id);

        $this->assertSame('INV-000001', $invoice->invoice_number);
        $this->assertSame('confirmed', $invoice->status);
        $this->assertSame('236.00', $invoice->grand_total);
        $this->assertSame('8.0000', $product->stockLevels()->firstOrFail()->quantity);
        $entry = JournalEntry::query()->where('source_id', $invoice->id)->where('source_type', $invoice->getMorphClass())->firstOrFail();
        $this->assertSame(
            $entry->lines()->sum('debit'),
            $entry->lines()->sum('credit'),
        );

        $product->update(['name' => 'Renamed later', 'sale_price' => 999]);
        $customer->update(['name' => 'Changed customer', 'primary_phone' => '9999999999']);
        $invoice->refresh()->load('items');
        $this->assertSame('Original customer', $invoice->customer_name);
        $this->assertSame('Original product', $invoice->items->first()->description);
        $this->assertSame('100.00', $invoice->items->first()->rate);

        foreach (['customers.view', 'accounting.view', 'invoices.view', 'invoices.cancel'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['customers.view', 'accounting.view', 'invoices.view', 'invoices.cancel']);
        $this->actingAs($user)->get(route('invoices.index'))
            ->assertOk()
            ->assertSeeText('Actions')
            ->assertSeeText('Delete')
            ->assertSee('x-data="transactionDelete"', false)
            ->assertSee('@click="open"', false)
            ->assertSee(route('invoices.cancel', $invoice), false);
        $this->actingAs($user)->get(route('customers.purchase-history', $customer))
            ->assertOk()
            ->assertSeeText('Old bills / invoices')
            ->assertSeeText('INV-000001')
            ->assertSeeText('View bill');
        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertSeeText('PRD-1')
            ->assertSeeText('2 × ₹100.00 = ₹200.00')
            ->assertSeeText('INV-000001')
            ->assertSeeText('Actions')
            ->assertSeeText('Delete')
            ->assertDontSeeText($entry->entry_number);
        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSeeText('Quantity × rate = amount')
            ->assertSeeText('Actions')
            ->assertSeeText('Delete')
            ->assertSeeText('2 × ₹100.00 = ₹200.00');
        $this->actingAs($user)->get(route('accounting.customers.ledger.download', [
            $customer, 'from' => now()->toDateString(), 'to' => now()->toDateString(), 'format' => 'pdf',
        ]))->assertOk()->assertDownload('ledger-cus-0001-'.now()->toDateString().'-to-'.now()->toDateString().'.pdf');
        $this->actingAs($user)->get(route('accounting.customers.ledger.download', [
            $customer, 'from' => '1900-01-01', 'to' => now()->toDateString(), 'format' => 'xlsx',
        ]))->assertOk()->assertDownload('ledger-cus-0001-1900-01-01-to-'.now()->toDateString().'.xlsx');
    }

    public function test_partial_payment_updates_invoice_and_posts_customer_advance_reliably(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        $this->assertEquals(236.0, (float) DB::table('journal_lines')->where('customer_id', $customer->id)->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance'));
        $method = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = DB::table('bank_accounts')->where('is_default', true)->first();

        $payment = app(PaymentService::class)->receive([
            'payment_date' => now()->toDateString(), 'customer_id' => $customer->id,
            'amount' => '150.00', 'payment_method_id' => $method->id, 'bank_account_id' => $bank->id,
        ], [['invoice_id' => $invoice->id, 'amount' => '100.00']], $user->id);

        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame('100.00', $invoice->amount_paid);
        $this->assertSame('136.00', $invoice->balance_due);
        $this->assertSame('50.00', $payment->unallocated_amount);
        $entry = JournalEntry::query()->where('source_id', $payment->id)->where('source_type', $payment->getMorphClass())->firstOrFail();
        $this->assertEquals(150.0, (float) $entry->lines()->sum('debit'));
        $this->assertEquals(150.0, (float) $entry->lines()->sum('credit'));
        $this->assertNull($entry->lines()->where('account_id', $bank->account_id)->value('customer_id'));
        $this->assertEquals(150.0, (float) $entry->lines()->where('customer_id', $customer->id)->sum('credit'));
        $this->assertEquals(86.0, (float) DB::table('journal_lines')->where('customer_id', $customer->id)->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance'));
    }

    public function test_simple_receipt_auto_applies_to_oldest_bill_and_disappears_from_ledger_after_cancellation(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        foreach (['payments.view', 'payments.create', 'payments.cancel', 'accounting.view', 'customers.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['payments.view', 'payments.create', 'payments.cancel', 'accounting.view', 'customers.view']);
        $method = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = DB::table('bank_accounts')->where('is_default', true)->first();

        $this->actingAs($user)->post(route('payments.store'), [
            'customer_id' => $customer->id,
            'payment_date' => now()->toDateString(),
            'amount' => '150.00',
            'payment_method_id' => $method->id,
            'bank_account_id' => $bank->id,
        ])->assertRedirect();

        $payment = Payment::query()->firstOrFail();
        $this->assertSame('0.00', $payment->unallocated_amount);
        $this->assertSame('150.00', $invoice->fresh()->amount_paid);
        $this->assertSame('86.00', $invoice->fresh()->balance_due);
        $this->assertEquals(86.0, (float) DB::table('journal_lines')->where('customer_id', $customer->id)->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance'));

        $this->actingAs($user)->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText('Actions')
            ->assertSeeText('Delete')
            ->assertSee('x-data="transactionDelete"', false)
            ->assertSee('@click="open"', false)
            ->assertSee(route('payments.cancel', $payment), false);

        $this->actingAs($user)->get(route('payments.create', ['customer' => $customer->ulid]))
            ->assertOk()
            ->assertSeeText('oldest unpaid bills update automatically')
            ->assertDontSeeText('Allocate to invoices')
            ->assertDontSeeText('Customer advance');
        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertSeeText($payment->receipt_number)
            ->assertSeeText('PAYMENT');

        app(PaymentService::class)->cancel($payment, $user->id, 'Entered by mistake');

        $this->assertSame('0.00', $invoice->fresh()->amount_paid);
        $this->assertSame('236.00', $invoice->fresh()->balance_due);
        $this->assertDatabaseHas('journal_entries', [
            'source_type' => $payment->getMorphClass(), 'source_id' => $payment->id, 'posting_type' => 'reversal',
        ]);

        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('payments.index'))
            ->assertOk()
            ->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('accounting.journals.index'))
            ->assertOk()
            ->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('payments.show', $payment))->assertNotFound();
        $this->actingAs($user)->get(route('payments.pdf', $payment))->assertNotFound();
        $this->actingAs($user)->get(route('payments.recycle-bin'))
            ->assertOk()
            ->assertSeeText($payment->receipt_number)
            ->assertSeeText('Entered by mistake');

        $this->actingAs($user)->post(route('payments.restore', $payment))->assertRedirect(route('payments.show', $payment));

        $payment->refresh();
        $this->assertSame('confirmed', $payment->status);
        $this->assertNull($payment->cancelled_at);
        $this->assertSame('150.00', $invoice->fresh()->amount_paid);
        $this->assertSame('86.00', $invoice->fresh()->balance_due);
        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => $payment->getMorphClass(), 'source_id' => $payment->id, 'posting_type' => 'reversal',
        ]);
        $this->actingAs($user)->get(route('payments.recycle-bin'))
            ->assertOk()
            ->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('accounting.journals.index'))
            ->assertOk()
            ->assertSeeText($payment->receipt_number);
        $this->assertEquals(86.0, (float) DB::table('journal_lines')->where('customer_id', $customer->id)->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance'));
    }

    public function test_multiple_named_charges_are_saved_totalled_and_posted_in_balance(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $data = $this->invoiceData($customer, $product, $location);
        $data['charges'] = [
            ['label' => 'Packing', 'amount' => '12.50'],
            ['label' => 'Loading', 'amount' => '7.50'],
        ];

        $invoice = app(SalesInvoiceService::class)->createDraft($data, $user->id);

        $this->assertSame('20.00', $invoice->additional_charge);
        $this->assertSame('256.00', $invoice->grand_total);
        $this->assertSame(['Packing', 'Loading'], $invoice->charges->pluck('label')->all());

        $invoice = app(SalesInvoiceService::class)->confirm($invoice, $user->id);
        $entry = JournalEntry::query()->where('source_id', $invoice->id)->where('source_type', $invoice->getMorphClass())->firstOrFail();
        $this->assertSame($entry->lines()->sum('debit'), $entry->lines()->sum('credit'));
    }

    public function test_cancelling_unpaid_invoice_restores_stock_and_reverses_journal(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );

        $cancelled = app(SalesInvoiceService::class)->cancel($invoice, $user->id, 'Customer cancelled');

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame('10.0000', $product->stockLevels()->firstOrFail()->quantity);
        $this->assertDatabaseHas('journal_entries', ['source_id' => $invoice->id, 'posting_type' => 'reversal']);
        $this->assertDatabaseHas('stock_movements', ['source_id' => $invoice->id, 'type' => 'SALE_RETURN']);

        foreach (['customers.view', 'accounting.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['customers.view', 'accounting.view']);
        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertDontSeeText($invoice->invoice_number);
        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertDontSeeText($invoice->invoice_number);
    }

    public function test_deleted_bill_can_be_restored_from_the_bill_recycle_bin(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        $entry = JournalEntry::query()->where('source_id', $invoice->id)->where('source_type', $invoice->getMorphClass())->firstOrFail();
        $this->assertSame('8.0000', $product->stockLevels()->firstOrFail()->quantity);

        app(SalesInvoiceService::class)->cancel($invoice, $user->id, 'Duplicate bill');
        $this->assertSame('10.0000', $product->stockLevels()->firstOrFail()->quantity);

        foreach (['invoices.view', 'invoices.cancel', 'customers.view', 'accounting.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['invoices.view', 'invoices.cancel', 'customers.view', 'accounting.view']);
        $this->actingAs($user)->get(route('invoices.recycle-bin'))
            ->assertOk()
            ->assertSeeText('Bill Recycle Bin')
            ->assertSeeText($invoice->invoice_number)
            ->assertSeeText('Duplicate bill')
            ->assertSee(route('invoices.restore', $invoice), false);

        $this->actingAs($user)->post(route('invoices.restore', $invoice))
            ->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('confirmed', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
        $this->assertSame('236.00', $invoice->balance_due);
        $this->assertSame('8.0000', $product->stockLevels()->firstOrFail()->quantity);
        $this->assertSame('posted', $entry->fresh()->status);
        $this->assertDatabaseMissing('journal_entries', [
            'source_id' => $invoice->id, 'source_type' => $invoice->getMorphClass(), 'posting_type' => 'reversal',
        ]);
        $this->actingAs($user)->get(route('invoices.recycle-bin'))
            ->assertOk()
            ->assertDontSeeText($invoice->invoice_number);
    }

    public function test_selected_deleted_bill_is_permanently_removed_from_recycle_bin_accounting_and_stock(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        $entry = JournalEntry::query()->where('source_id', $invoice->id)->where('source_type', $invoice->getMorphClass())->firstOrFail();
        app(SalesInvoiceService::class)->cancel($invoice, $user->id, 'Duplicate bill');

        foreach (['invoices.cancel', 'accounting.view', 'inventory.view', 'customers.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['invoices.cancel', 'accounting.view', 'inventory.view', 'customers.view']);
        $this->actingAs($user)->post(route('invoices.recycle-bin.bulk'), [
            'action' => 'delete', 'ids' => [$invoice->ulid], 'password' => 'password',
        ])->assertRedirect();

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
        $this->assertDatabaseMissing('journal_entries', ['id' => $entry->id]);
        $this->assertDatabaseMissing('stock_movements', ['source_id' => $invoice->id]);
        $this->actingAs($user)->get(route('invoices.recycle-bin'))->assertOk()->assertDontSeeText($invoice->invoice_number);
        $this->actingAs($user)->get(route('accounting.journals.index'))->assertOk()->assertDontSeeText($invoice->invoice_number);
        $this->actingAs($user)->get(route('inventory.movements'))->assertOk()->assertDontSeeText($invoice->invoice_number);
    }

    public function test_selected_deleted_payment_is_permanently_removed_from_recycle_bin_and_accounting(): void
    {
        [$user, $customer] = $this->fixtures();
        $method = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = DB::table('bank_accounts')->where('is_default', true)->firstOrFail();
        $payment = app(PaymentService::class)->receive([
            'payment_date' => now()->toDateString(), 'customer_id' => $customer->id,
            'amount' => '150.00', 'payment_method_id' => $method->id, 'bank_account_id' => $bank->id,
        ], [], $user->id);
        $entry = JournalEntry::query()->where('source_id', $payment->id)->where('source_type', $payment->getMorphClass())->firstOrFail();
        app(PaymentService::class)->cancel($payment, $user->id, 'Entered by mistake');

        foreach (['payments.cancel', 'accounting.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['payments.cancel', 'accounting.view']);
        $this->actingAs($user)->post(route('payments.recycle-bin.bulk'), [
            'action' => 'delete', 'ids' => [$payment->ulid], 'password' => 'password',
        ])->assertRedirect();

        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertDatabaseMissing('journal_entries', ['id' => $entry->id]);
        $this->actingAs($user)->get(route('payments.recycle-bin'))->assertOk()->assertDontSeeText($payment->receipt_number);
        $this->actingAs($user)->get(route('accounting.journals.index'))->assertOk()->assertDontSeeText($payment->receipt_number);
    }

    public function test_deleting_partially_paid_bill_keeps_receipt_as_advance_and_accounting_stays_reversible(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        $method = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = DB::table('bank_accounts')->where('is_default', true)->firstOrFail();
        $payment = app(PaymentService::class)->receive([
            'payment_date' => now()->toDateString(), 'customer_id' => $customer->id,
            'amount' => '150.00', 'payment_method_id' => $method->id, 'bank_account_id' => $bank->id,
        ], [['invoice_id' => $invoice->id, 'amount' => '150.00']], $user->id);

        $cancelled = app(SalesInvoiceService::class)->cancel($invoice, $user->id, 'Duplicate bill');

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame('0.00', $cancelled->amount_paid);
        $this->assertSame('150.00', $payment->fresh()->unallocated_amount);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertSame('10.0000', $product->stockLevels()->firstOrFail()->quantity);

        $ledger = app(CustomerLedgerService::class);
        $this->assertCount(1, $ledger->visibleLines($customer));
        $this->assertSame(-150.0, $ledger->balance($customer));

        $paymentEntry = JournalEntry::query()->where('source_type', $payment->getMorphClass())
            ->where('source_id', $payment->id)->where('posting_type', 'primary')->firstOrFail();
        $accounts = app(AccountResolver::class);
        $this->assertEquals(0.0, (float) $paymentEntry->lines()->where('account_id', $accounts->role('accounts_receivable')->id)->sum('credit'));
        $this->assertEquals(150.0, (float) $paymentEntry->lines()->where('account_id', $accounts->role('customer_advances')->id)->sum('credit'));

        app(PaymentService::class)->cancel($payment, $user->id, 'Receipt entered by mistake');
        $this->assertCount(0, $ledger->visibleLines($customer));
        $this->assertCount(0, DB::table('journal_entries as je')
            ->join('journal_lines as jl', 'jl.journal_entry_id', '=', 'je.id')
            ->select('je.id')->groupBy('je.id')
            ->havingRaw('ABS(SUM(jl.debit) - SUM(jl.credit)) > 0.005')->get());
    }

    public function test_financial_failure_rolls_back_number_stock_and_journal(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $invoice = app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id);
        DB::table('accounts')->where('system_role', 'sales')->update(['is_active' => false]);

        try {
            app(SalesInvoiceService::class)->confirm($invoice, $user->id);
            $this->fail('Expected confirmation to fail when the mapped sales account is inactive.');
        } catch (\Throwable) {
            $invoice->refresh();
            $this->assertSame('draft', $invoice->status);
            $this->assertNull($invoice->invoice_number);
            $this->assertSame('10.0000', $product->stockLevels()->firstOrFail()->quantity);
            $this->assertSame(1, DB::table('stock_movements')->count());
            $this->assertSame(0, JournalEntry::query()->count());
            $this->assertDatabaseMissing('number_sequences', ['document_type' => 'invoice']);
        }
    }

    public function test_owner_can_override_tax_per_bill_item_and_stock_location_is_automatic(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        $data = $this->invoiceData($customer, $product, $location);
        $data['items'][0]['tax_rate'] = 5;
        $data['items'][0]['tax_inclusive'] = false;

        $invoice = app(SalesInvoiceService::class)->createDraft($data, $user->id);
        $item = $invoice->items->firstOrFail();

        $this->assertSame('210.00', $invoice->grand_total);
        $this->assertSame('10.00', $invoice->tax_total);
        $this->assertSame('5.0000', $item->tax_rate);
        $this->assertSame($location->id, $item->stock_location_id);
    }

    public function test_full_invoice_fields_discounts_shipping_and_intra_state_tax_post_balanced_journal(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        $data = $this->invoiceData($customer, $product, $location);
        $data['due_date'] = now()->addDays(14)->toDateString();
        $data['reference'] = 'GM-PO-1';
        $data['billing_address'] = 'Billing address';
        $data['shipping_address'] = 'Delivery address';
        $data['supply_state'] = 'Haryana';
        $data['tax_mode'] = 'intra';
        $data['terms'] = 'Payment within 14 days';
        $data['invoice_discount_type'] = 'flat';
        $data['invoice_discount_value'] = 20;
        $data['shipping_charge'] = 5;
        $data['items'][0]['discount_type'] = 'flat';
        $data['items'][0]['discount_value'] = 10;

        $invoice = app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($data, $user->id), $user->id,
        );

        $this->assertSame('205.60', $invoice->grand_total);
        $this->assertSame('10.00', $invoice->item_discount);
        $this->assertSame('20.00', $invoice->invoice_discount);
        $this->assertSame('15.30', $invoice->cgst);
        $this->assertSame('15.30', $invoice->sgst);
        $this->assertSame('GM-PO-1', $invoice->reference);
        $this->assertSame('Delivery address', $invoice->shipping_address);
        $this->assertSame('Payment within 14 days', $invoice->terms);
        $this->assertSame($location->id, $invoice->items->firstOrFail()->stock_location_id);
        $entry = JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->firstOrFail();
        $this->assertEquals((float) $entry->lines()->sum('debit'), (float) $entry->lines()->sum('credit'));
    }

    public function test_repeated_bill_submission_token_opens_the_same_invoice_instead_of_creating_duplicates(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        foreach (['invoices.view', 'invoices.create', 'invoices.confirm'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['invoices.view', 'invoices.create', 'invoices.confirm']);

        $data = $this->invoiceData($customer, $product, $location);
        $data['action'] = 'confirm';
        $data['submission_token'] = (string) Str::uuid();
        $data['items'][0]['tax_rate'] = 18;
        $data['items'][0]['tax_inclusive'] = false;

        $this->actingAs($user)->post(route('invoices.store'), $data)->assertRedirect();
        $invoice = Invoice::query()->sole();
        $this->actingAs($user)->post(route('invoices.store'), $data)
            ->assertRedirect(route('invoices.show', $invoice))
            ->assertSessionHas('status', 'This bill was already created. Opening the existing bill.');

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertSame('8.0000', $product->stockLevels()->firstOrFail()->quantity);
    }

    public function test_customer_ledger_separates_outstanding_and_advance_with_one_row_per_receipt(): void
    {
        [$user, $customer, $product, $location] = $this->fixtures();
        app(InventoryService::class)->move($product, $location, 'OPENING', 10, 60, 'Opening', $user->id);
        app(SalesInvoiceService::class)->confirm(
            app(SalesInvoiceService::class)->createDraft($this->invoiceData($customer, $product, $location), $user->id),
            $user->id,
        );
        $method = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = DB::table('bank_accounts')->where('is_default', true)->firstOrFail();
        $payment = app(PaymentService::class)->receiveAutomatically([
            'payment_date' => now()->toDateString(), 'customer_id' => $customer->id,
            'amount' => '300.00', 'payment_method_id' => $method->id, 'bank_account_id' => $bank->id,
        ], $user->id);

        $ledger = app(CustomerLedgerService::class);
        $balance = $ledger->configuredOpening($customer);
        $rows = $ledger->visibleLines($customer)->map(function ($line) use ($ledger, &$balance): array {
            return $ledger->present($line, $balance);
        });
        $this->assertCount(2, $rows);
        $this->assertCount(1, $rows->where('reference', $payment->receipt_number));
        $this->assertSame(0.0, $rows->last()['outstanding']);
        $this->assertSame(64.0, $rows->last()['advance']);

        foreach (['customers.view', 'accounting.view'] as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['customers.view', 'accounting.view']);
        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSeeText('Total outstanding')
            ->assertSeeText('Advance payment')
            ->assertSeeText('Bill amount (+)')
            ->assertSeeText('Payment / return (-)')
            ->assertSeeText('₹64.00');
        $this->actingAs($user)->get(route('accounting.customers.ledger', $customer))
            ->assertOk()
            ->assertSeeText('Outstanding')
            ->assertSeeText('Advance payment')
            ->assertSeeText('₹64.00');
        $this->actingAs($user)->get(route('accounting.customers.ledger.download', [
            $customer, 'from' => now()->toDateString(), 'to' => now()->toDateString(), 'format' => 'pdf',
        ]))->assertOk();
        $this->actingAs($user)->get(route('accounting.customers.ledger.download', [
            $customer, 'from' => now()->toDateString(), 'to' => now()->toDateString(), 'format' => 'xlsx',
        ]))->assertOk();
    }

    private function fixtures(): array
    {
        $user = User::factory()->create();
        FinancialYear::query()->create([
            'name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31',
            'is_current' => true, 'status' => 'open',
        ]);
        $this->seed(AccountingSeeder::class);
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-0001', 'name' => 'Original customer',
            'primary_phone' => '9876543210', 'primary_phone_normalized' => '919876543210',
            'status' => 'active', 'created_by' => $user->id,
        ]);
        $tax = TaxRate::query()->create([
            'name' => 'GST 18%', 'rate' => 18, 'cgst_rate' => 9, 'sgst_rate' => 9,
            'igst_rate' => 18, 'is_active' => true,
        ]);
        $location = StockLocation::query()->create(['name' => 'Main Store', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Original product', 'sku' => 'PRD-1', 'sale_price' => 100,
            'purchase_price' => 60, 'tax_rate_id' => $tax->id, 'type' => 'product',
            'track_inventory' => true, 'status' => 'active', 'created_by' => $user->id,
        ]);

        return [$user, $customer, $product, $location];
    }

    private function invoiceData(Customer $customer, Product $product, StockLocation $location): array
    {
        return [
            'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'invoice_discount_type' => 'percentage', 'invoice_discount_value' => 0,
            'shipping_charge' => 0, 'additional_charge' => 0, 'round_off' => 0,
            'items' => [[
                'product_id' => $product->id, 'stock_location_id' => $location->id,
                'description' => 'Original product', 'quantity' => 2, 'rate' => 100,
                'discount_type' => 'percentage', 'discount_value' => 0,
            ]],
        ];
    }
}
