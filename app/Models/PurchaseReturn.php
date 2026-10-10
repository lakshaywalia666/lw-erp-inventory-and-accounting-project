<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['return_number', 'purchase_id', 'supplier_id', 'return_date', 'grand_total', 'reason', 'status', 'created_by'])]
class PurchaseReturn extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (PurchaseReturn $return) => $return->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    protected function casts(): array
    {
        return ['return_date' => 'date', 'grand_total' => 'decimal:2'];
    }
}
