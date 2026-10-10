<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['return_number', 'invoice_id', 'customer_id', 'return_date', 'subtotal', 'tax_total', 'grand_total', 'status', 'reason', 'created_by'])]
class SalesReturn extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (SalesReturn $return) => $return->ulid ??= (string) Str::ulid());
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class);
    }
}
