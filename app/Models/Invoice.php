<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'invoice_number', 'invoice_date', 'due_date', 'financial_year_id', 'customer_id', 'status',
    'reference', 'salesperson_id', 'customer_name', 'customer_phone', 'billing_address',
    'shipping_address', 'customer_tax_id', 'business_name', 'business_address', 'business_tax_id',
    'business_state', 'supply_state', 'tax_mode', 'subtotal', 'item_discount',
    'invoice_discount_type', 'invoice_discount_value', 'invoice_discount', 'taxable_amount',
    'cgst', 'sgst', 'igst', 'tax_total', 'shipping_charge', 'additional_charge', 'round_off',
    'grand_total', 'amount_paid', 'balance_due', 'notes', 'terms', 'pdf_template', 'pdf_settings', 'confirmed_at',
    'confirmed_by', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'created_by', 'updated_by',
])]
class Invoice extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Invoice $invoice) => $invoice->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('display_order');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(InvoiceCharge::class)->orderBy('display_order');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'allocatable_id')->where('allocatable_type', $this->getMorphClass());
    }

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'due_date' => 'date', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'subtotal' => 'decimal:2', 'item_discount' => 'decimal:2', 'invoice_discount_value' => 'decimal:2',
            'invoice_discount' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'cgst' => 'decimal:2',
            'sgst' => 'decimal:2', 'igst' => 'decimal:2', 'tax_total' => 'decimal:2', 'shipping_charge' => 'decimal:2',
            'additional_charge' => 'decimal:2', 'round_off' => 'decimal:2', 'grand_total' => 'decimal:2',
            'amount_paid' => 'decimal:2', 'balance_due' => 'decimal:2', 'pdf_settings' => 'array',
        ];
    }
}
