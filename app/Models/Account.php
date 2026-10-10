<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['code', 'name', 'type', 'subtype', 'parent_id', 'normal_balance', 'system_role', 'allow_manual_entries', 'is_active'])]
class Account extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Account $account) => $account->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    protected function casts(): array
    {
        return ['allow_manual_entries' => 'boolean', 'is_active' => 'boolean'];
    }
}
