<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'supplier_code', 'name', 'company_name', 'phone', 'phone_normalized', 'email',
    'tax_id', 'address_line_1', 'address_line_2', 'city', 'state', 'country',
    'postal_code', 'opening_balance', 'opening_balance_type', 'credit_period_days',
    'notes', 'status', 'created_by', 'updated_by',
])]
class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => 'active', 'country' => 'India', 'opening_balance' => 0, 'opening_balance_type' => 'credit'];

    protected static function booted(): void
    {
        static::creating(fn (Supplier $supplier) => $supplier->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2'];
    }
}
