<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

#[Fillable(['expense_number', 'expense_date', 'expense_category_id', 'amount', 'tax_amount', 'bank_account_id', 'reference', 'vendor', 'description', 'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'created_by'])]
class Expense extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Expense $expense) => $expense->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'cancelled_at' => 'datetime'];
    }
}
