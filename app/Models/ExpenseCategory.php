<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'account_id', 'is_active'])]
class ExpenseCategory extends Model
{
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
