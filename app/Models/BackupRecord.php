<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['type', 'disk', 'path', 'filename', 'size', 'sha256', 'status', 'metadata', 'created_by'])]
class BackupRecord extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (BackupRecord $backup) => $backup->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
