<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['financial_year_id', 'locked_through', 'reason', 'locked_by', 'reopened_at', 'reopened_by', 'reopen_reason'])]
class PeriodLock extends Model
{
    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    protected function casts(): array
    {
        return ['locked_through' => 'date', 'reopened_at' => 'datetime'];
    }
}
