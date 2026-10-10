<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'code', 'requires_reference', 'is_active'])]
class PaymentMethod extends Model
{
    protected function casts(): array
    {
        return ['requires_reference' => 'boolean', 'is_active' => 'boolean'];
    }
}
