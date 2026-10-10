<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'rate', 'cgst_rate', 'sgst_rate', 'igst_rate', 'is_inclusive', 'is_exempt', 'is_active'])]
class TaxRate extends Model
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4', 'cgst_rate' => 'decimal:4', 'sgst_rate' => 'decimal:4',
            'igst_rate' => 'decimal:4', 'is_inclusive' => 'boolean', 'is_exempt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
