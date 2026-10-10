<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['quotation_number', 'document_type', 'document_date', 'valid_until', 'customer_id', 'customer_name', 'customer_phone', 'billing_address', 'customer_tax_id', 'status', 'subtotal', 'discount_total', 'tax_total', 'grand_total', 'notes', 'terms', 'converted_invoice_id', 'created_by'])]
class Quotation extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Quotation $quotation) => $quotation->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    protected function casts(): array
    {
        return ['document_date' => 'date', 'valid_until' => 'date', 'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'grand_total' => 'decimal:2'];
    }
}
