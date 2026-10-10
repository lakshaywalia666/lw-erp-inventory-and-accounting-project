<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['name', 'starts_on', 'ends_on', 'is_current', 'status', 'locked_at', 'locked_by'])]
class FinancialYear extends Model
{
    protected static function booted(): void
    {
        static::creating(function (FinancialYear $year): void {
            $year->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
            'locked_at' => 'datetime',
        ];
    }
}
