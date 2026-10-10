<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'product_id', 'stock_location_id', 'description', 'sku', 'hsn_sac', 'unit_name', 'quantity', 'rate', 'cost_snapshot',
    'discount_type', 'discount_value', 'discount_amount', 'invoice_discount_share', 'taxable_amount',
    'tax_rate', 'tax_inclusive', 'cgst_rate', 'sgst_rate', 'igst_rate', 'cgst_amount', 'sgst_amount',
    'igst_amount', 'tax_amount', 'line_total', 'display_order',
])]
class InvoiceItem extends Model
{
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'rate' => 'decimal:2', 'cost_snapshot' => 'decimal:6',
            'discount_value' => 'decimal:2', 'discount_amount' => 'decimal:2', 'invoice_discount_share' => 'decimal:2',
            'taxable_amount' => 'decimal:2', 'tax_rate' => 'decimal:4', 'tax_inclusive' => 'boolean',
            'cgst_rate' => 'decimal:4', 'sgst_rate' => 'decimal:4', 'igst_rate' => 'decimal:4',
            'cgst_amount' => 'decimal:2', 'sgst_amount' => 'decimal:2', 'igst_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2',
        ];
    }
}
