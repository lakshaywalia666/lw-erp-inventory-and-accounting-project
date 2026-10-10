<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'symbol', 'base_unit_id', 'conversion_factor', 'decimal_places', 'status'])]
class Unit extends Model
{
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_unit_id');
    }

    protected function casts(): array
    {
        return ['conversion_factor' => 'decimal:6'];
    }
}
