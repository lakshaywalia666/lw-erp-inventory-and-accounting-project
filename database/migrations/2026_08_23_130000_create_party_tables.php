<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('customer_code', 40)->unique();
            $table->string('name', 190)->index();
            $table->string('primary_phone', 32);
            $table->string('primary_phone_normalized', 24)->index();
            $table->string('secondary_phone', 32)->nullable();
            $table->string('secondary_phone_normalized', 24)->nullable()->index();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('whatsapp_normalized', 24)->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('company_name', 190)->nullable()->index();
            $table->string('tax_id', 50)->nullable()->index();
            $table->string('category', 80)->nullable()->index();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->string('opening_balance_type', 10)->default('debit');
            $table->decimal('credit_limit', 18, 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('last_transaction_at')->nullable()->index();
            $table->foreignId('merged_into_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'name']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('line_1', 255)->nullable();
            $table->string('line_2', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->default('India');
            $table->string('postal_code', 20)->nullable();
            $table->boolean('is_default')->default(true);
            $table->timestamps();
            $table->index(['customer_id', 'type']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('color', 20)->default('slate');
            $table->timestamps();
        });

        Schema::create('customer_tag', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['customer_id', 'tag_id']);
        });

        Schema::create('customer_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('customer_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('target_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('merged_by')->constrained('users')->restrictOnDelete();
            $table->json('moved_counts');
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_customer_id', 'created_at']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('supplier_code', 40)->unique();
            $table->string('name', 190)->index();
            $table->string('company_name', 190)->nullable()->index();
            $table->string('phone', 32)->nullable();
            $table->string('phone_normalized', 24)->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('tax_id', 50)->nullable()->index();
            $table->string('address_line_1', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->default('India');
            $table->string('postal_code', 20)->nullable();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->string('opening_balance_type', 10)->default('credit');
            $table->unsignedSmallInteger('credit_period_days')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('module', 40);
            $table->string('key', 80);
            $table->string('label', 100);
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['module', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_definition_id')->constrained()->cascadeOnDelete();
            $table->morphs('fieldable');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['custom_field_definition_id', 'fieldable_type', 'fieldable_id'], 'custom_field_value_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customer_merges');
        Schema::dropIfExists('customer_notes');
        Schema::dropIfExists('customer_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
