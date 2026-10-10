<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'customer_code', 'name', 'primary_phone', 'primary_phone_normalized', 'secondary_phone',
    'secondary_phone_normalized', 'whatsapp_number', 'whatsapp_normalized', 'email',
    'company_name', 'tax_id', 'category', 'opening_balance', 'opening_balance_type',
    'credit_limit', 'notes', 'status', 'last_transaction_at', 'merged_into_id',
    'created_by', 'updated_by',
])]
class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => 'active', 'opening_balance' => 0, 'opening_balance_type' => 'debit'];

    protected static function booted(): void
    {
        static::creating(fn (Customer $customer) => $customer->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function notesHistory(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function billingAddress(): ?CustomerAddress
    {
        return $this->addresses->firstWhere('type', 'billing');
    }

    public function shippingAddress(): ?CustomerAddress
    {
        return $this->addresses->firstWhere('type', 'shipping');
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'last_transaction_at' => 'datetime',
        ];
    }
}
