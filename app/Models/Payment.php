<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['receipt_number', 'type', 'payment_date', 'customer_id', 'supplier_id', 'amount', 'unallocated_amount', 'payment_method_id', 'bank_account_id', 'reference', 'notes', 'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'created_by'])]
class Payment extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Payment $payment) => $payment->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    protected function casts(): array
    {
        return ['payment_date' => 'date', 'amount' => 'decimal:2', 'unallocated_amount' => 'decimal:2', 'cancelled_at' => 'datetime'];
    }
}
