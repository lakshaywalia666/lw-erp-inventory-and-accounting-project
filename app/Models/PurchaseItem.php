<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'stock_location_id', 'description', 'sku', 'hsn_sac', 'quantity', 'rate', 'discount_amount', 'taxable_amount', 'tax_rate', 'tax_amount', 'line_total'])]
class PurchaseItem extends Model
{
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'rate' => 'decimal:6', 'discount_amount' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'tax_rate' => 'decimal:4', 'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2'];
    }
}
