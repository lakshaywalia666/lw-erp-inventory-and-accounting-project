<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

#[Fillable(['entry_number', 'entry_date', 'financial_year_id', 'reference', 'source_type', 'source_id', 'posting_type', 'description', 'status', 'reversed_entry_id', 'created_by'])]
class JournalEntry extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (JournalEntry $entry) => $entry->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function scopeWithoutDeletedPayments(Builder $query): Builder
    {
        return $this->scopeWithoutDeletedTransactions($query);
    }

    /** Hide journals belonging to cancelled bills or receipts from normal reports. */
    public function scopeWithoutDeletedTransactions(Builder $query): Builder
    {
        $paymentType = (new Payment)->getMorphClass();
        $invoiceType = (new Invoice)->getMorphClass();

        return $query->where(function (Builder $query) use ($paymentType, $invoiceType): void {
            $query->whereNull('source_type')
                ->orWhere(function (Builder $query) use ($paymentType, $invoiceType): void {
                    $query->where('source_type', '!=', $paymentType)
                        ->where('source_type', '!=', $invoiceType);
                })
                ->orWhere(function (Builder $query) use ($paymentType): void {
                    $query->where('source_type', $paymentType)
                        ->whereNotIn('source_id', Payment::query()->where('status', 'cancelled')->select('id'));
                })
                ->orWhere(function (Builder $query) use ($invoiceType): void {
                    $query->where('source_type', $invoiceType)
                        ->whereNotIn('source_id', Invoice::query()->where('status', 'cancelled')->select('id'));
                });
        });
    }

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }
}
