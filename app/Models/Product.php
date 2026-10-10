<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'type', 'name', 'sku', 'barcode', 'category_id', 'brand_id', 'unit_id',
    'purchase_price', 'sale_price', 'mrp', 'tax_rate_id', 'hsn_sac', 'minimum_stock',
    'maximum_stock', 'reorder_level', 'default_location', 'track_inventory',
    'allow_batches', 'description', 'notes', 'image_path', 'status', 'created_by', 'updated_by',
])]
class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['type' => 'product', 'track_inventory' => true, 'allow_batches' => false, 'status' => 'active'];

    protected static function booted(): void
    {
        static::creating(fn (Product $product) => $product->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getCurrentStockAttribute(): string
    {
        if ($this->relationLoaded('stockLevels')) {
            return number_format((float) $this->stockLevels->sum('quantity'), 4, '.', '');
        }

        return number_format((float) $this->stockLevels()->sum('quantity'), 4, '.', '');
    }

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2', 'sale_price' => 'decimal:2', 'mrp' => 'decimal:2',
            'minimum_stock' => 'decimal:4', 'maximum_stock' => 'decimal:4', 'reorder_level' => 'decimal:4',
            'track_inventory' => 'boolean', 'allow_batches' => 'boolean',
        ];
    }
}
