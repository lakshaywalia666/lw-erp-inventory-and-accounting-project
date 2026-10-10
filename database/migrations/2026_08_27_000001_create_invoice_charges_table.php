<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);
            $table->decimal('amount', 18, 2);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['invoice_id', 'display_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_charges');
    }
};
