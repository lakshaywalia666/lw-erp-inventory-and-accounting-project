<?php

namespace App\Services\Security;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityEventLogger
{
    public function __construct(private readonly Request $request) {}

    /** @param array<string, mixed> $metadata */
    public function log(string $event, ?User $user = null, ?string $identity = null, array $metadata = []): void
    {
        SecurityEvent::query()->create([
            'user_id' => $user?->id,
            'event' => $event,
            'identity' => $identity ? Str::lower(Str::limit($identity, 190, '')) : null,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 1000, ''),
            'metadata' => $metadata,
        ]);
    }
}
