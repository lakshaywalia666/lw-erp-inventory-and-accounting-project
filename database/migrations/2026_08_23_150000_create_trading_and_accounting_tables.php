<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->string('type', 20)->index();
            $table->string('subtype', 50)->nullable()->index();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('normal_balance', 10);
            $table->string('system_role', 50)->nullable()->unique();
            $table->boolean('allow_manual_entries')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name', 120);
            $table->string('type', 20);
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('bank_name', 120)->nullable();
            $table->string('account_number_last4', 4)->nullable();
            $table->string('ifsc', 20)->nullable();
            $table->string('upi_id', 100)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('code', 30)->unique();
            $table->boolean('requires_reference')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('entry_number', 50)->unique();
            $table->date('entry_date')->index();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->string('reference', 100)->nullable()->index();
            $table->nullableMorphs('source');
            $table->string('posting_type', 40)->default('primary');
            $table->text('description');
            $table->string('status', 20)->default('posted')->index();
            $table->foreignId('reversed_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['source_type', 'source_id', 'posting_type'], 'journal_source_posting_unique');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('description', 500)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'journal_entry_id']);
            $table->index(['customer_id', 'journal_entry_id']);
            $table->index(['supplier_id', 'journal_entry_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('invoice_number', 60)->nullable()->unique();
            $table->date('invoice_date')->index();
            $table->date('due_date')->nullable()->index();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->string('reference', 100)->nullable()->index();
            $table->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 190);
            $table->string('customer_phone', 32);
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('customer_tax_id', 50)->nullable();
            $table->string('business_name', 190);
            $table->text('business_address')->nullable();
            $table->string('business_tax_id', 50)->nullable();
            $table->string('business_state', 100)->nullable();
            $table->string('supply_state', 100)->nullable();
            $table->string('tax_mode', 20)->default('none');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('item_discount', 18, 2)->default(0);
            $table->string('invoice_discount_type', 20)->nullable();
            $table->decimal('invoice_discount_value', 18, 2)->default(0);
            $table->decimal('invoice_discount', 18, 2)->default(0);
            $table->decimal('taxable_amount', 18, 2);
            $table->decimal('cgst', 18, 2)->default(0);
            $table->decimal('sgst', 18, 2)->default(0);
            $table->decimal('igst', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('shipping_charge', 18, 2)->default(0);
            $table->decimal('additional_charge', 18, 2)->default(0);
            $table->decimal('round_off', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2);
            $table->decimal('amount_paid', 18, 2)->default(0);
            $table->decimal('balance_due', 18, 2);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->string('pdf_template', 30)->default('modern');
            $table->json('pdf_settings')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('stock_location_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 500);
            $table->string('sku', 80)->nullable();
            $table->string('hsn_sac', 30)->nullable();
            $table->string('unit_name', 40)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('rate', 18, 2);
            $table->decimal('cost_snapshot', 18, 6)->default(0);
            $table->string('discount_type', 20)->nullable();
            $table->decimal('discount_value', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('invoice_discount_share', 18, 2)->default(0);
            $table->decimal('taxable_amount', 18, 2);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->boolean('tax_inclusive')->default(false);
            $table->decimal('cgst_rate', 8, 4)->default(0);
            $table->decimal('sgst_rate', 8, 4)->default(0);
            $table->decimal('igst_rate', 8, 4)->default(0);
            $table->decimal('cgst_amount', 18, 2)->default(0);
            $table->decimal('sgst_amount', 18, 2)->default(0);
            $table->decimal('igst_amount', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('quotation_number', 60)->unique();
            $table->string('document_type', 30)->default('quotation');
            $table->date('document_date');
            $table->date('valid_until')->nullable();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('customer_name', 190);
            $table->string('customer_phone', 32);
            $table->text('billing_address')->nullable();
            $table->string('customer_tax_id', 50)->nullable();
            $table->string('status', 30)->default('open');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('discount_total', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->foreignId('converted_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 500);
            $table->string('sku', 80)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('rate', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('receipt_number', 60)->unique();
            $table->string('type', 20);
            $table->date('payment_date')->index();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->decimal('unallocated_amount', 18, 2)->default(0);
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->string('reference', 150)->nullable()->index();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('confirmed')->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->morphs('allocatable');
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->unique(['payment_id', 'allocatable_type', 'allocatable_id'], 'payment_allocation_unique');
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('return_number', 60)->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2);
            $table->string('status', 20)->default('confirmed');
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('quantity', 18, 4);
            $table->decimal('rate', 18, 2);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->decimal('cost_snapshot', 18, 6)->default(0);
            $table->timestamps();
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('credit_note_number', 60)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('credit_note_date');
            $table->decimal('amount', 18, 2);
            $table->string('status', 20)->default('confirmed');
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('purchase_number', 60)->nullable()->unique();
            $table->string('supplier_invoice_number', 100)->nullable()->index();
            $table->date('purchase_date')->index();
            $table->date('due_date')->nullable();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('supplier_name', 190);
            $table->string('supplier_tax_id', 50)->nullable();
            $table->text('supplier_address')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('subtotal', 18, 2);
            $table->decimal('discount_total', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('additional_charge', 18, 2)->default(0);
            $table->decimal('round_off', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2);
            $table->decimal('amount_paid', 18, 2)->default(0);
            $table->decimal('balance_due', 18, 2);
            $table->text('notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_location_id')->constrained()->restrictOnDelete();
            $table->string('description', 500);
            $table->string('sku', 80)->nullable();
            $table->string('hsn_sac', 30)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('rate', 18, 6);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('taxable_amount', 18, 2);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('return_number', 60)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->decimal('grand_total', 18, 2);
            $table->text('reason');
            $table->string('status', 20)->default('confirmed');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->decimal('line_total', 18, 2);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('expense_number', 60)->unique();
            $table->date('expense_date')->index();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->string('reference', 150)->nullable();
            $table->string('vendor', 190)->nullable();
            $table->text('description');
            $table->string('status', 20)->default('confirmed');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->morphs('attachable');
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('sales_return_items');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('accounts');
    }
};
