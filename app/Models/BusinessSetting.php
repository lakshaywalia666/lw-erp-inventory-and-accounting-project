<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value', 'type', 'group', 'is_private', 'updated_by'])]
class BusinessSetting extends Model
{
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
        ];
    }
}
