<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

#[Fillable(['attachable_type', 'attachable_id', 'disk', 'path', 'original_name', 'mime_type', 'size', 'sha256', 'created_by'])]
class Attachment extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (Attachment $attachment) => $attachment->ulid ??= (string) Str::ulid());
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
