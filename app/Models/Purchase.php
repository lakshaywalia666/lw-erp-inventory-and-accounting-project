<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['purchase_number', 'supplier_invoice_number', 'purchase_date', 'due_date', 'financial_year_id', 'supplier_id', 'supplier_name', 'supplier_tax_id', 'supplier_address', 'status', 'subtotal', 'discount_total', 'tax_total', 'additional_charge', 'round_off', 'grand_total', 'amount_paid', 'balance_due', 'notes', 'confirmed_at', 'confirmed_by', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'created_by', 'updated_by'])]
class Purchase extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Purchase $purchase) => $purchase->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date', 'due_date' => 'date', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2',
            'additional_charge' => 'decimal:2', 'round_off' => 'decimal:2', 'grand_total' => 'decimal:2',
            'amount_paid' => 'decimal:2', 'balance_due' => 'decimal:2',
        ];
    }
}
