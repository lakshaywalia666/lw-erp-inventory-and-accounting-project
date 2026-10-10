<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['credit_note_number', 'customer_id', 'invoice_id', 'sales_return_id', 'credit_note_date', 'amount', 'status', 'reason', 'created_by'])]
class CreditNote extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (CreditNote $note) => $note->ulid ??= (string) Str::ulid());
    }
}
