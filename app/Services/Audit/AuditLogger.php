<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'transaction_pin', 'two_factor_secret',
        'two_factor_recovery_codes', 'token', 'secret',
    ];

    public function __construct(private readonly Request $request) {}

    /** @param array<string, mixed> $old @param array<string, mixed> $new @param array<string, mixed> $metadata */
    public function log(string $action, ?Model $subject = null, array $old = [], array $new = [], array $metadata = []): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'auditable_ulid' => $subject?->getAttribute('ulid'),
            'old_values' => $this->sanitize($old),
            'new_values' => $this->sanitize($new),
            'metadata' => $this->sanitize($metadata),
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 1000, ''),
            'request_id' => $this->request->attributes->get('request_id'),
        ]);
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function sanitize(array $values): array
    {
        return Arr::except($values, self::SENSITIVE_KEYS);
    }
}
