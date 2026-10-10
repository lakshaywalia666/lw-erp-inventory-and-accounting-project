<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['transfer_number', 'transfer_date', 'from_location_id', 'to_location_id', 'status', 'notes', 'created_by'])]
class StockTransfer extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (StockTransfer $transfer) => $transfer->ulid ??= (string) Str::ulid());
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    protected function casts(): array
    {
        return ['transfer_date' => 'date'];
    }
}
