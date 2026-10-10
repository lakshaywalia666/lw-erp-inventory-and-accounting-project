<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'document_type', 'financial_year_id', 'prefix', 'suffix', 'next_number',
    'padding', 'reset_each_year',
])]
class NumberSequence extends Model
{
    protected function casts(): array
    {
        return ['reset_each_year' => 'boolean'];
    }
}
