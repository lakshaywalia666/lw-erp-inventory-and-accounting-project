<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StockMovement extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (StockMovement $movement): void {
            $movement->ulid ??= (string) Str::ulid();
            $movement->created_at ??= now();
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'quantity_before' => 'decimal:4', 'quantity_change' => 'decimal:4',
            'quantity_after' => 'decimal:4', 'unit_cost' => 'decimal:6',
            'value_change' => 'decimal:2', 'created_at' => 'datetime',
        ];
    }
}
