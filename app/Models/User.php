<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'username', 'email', 'phone', 'phone_normalized', 'password', 'status',
    'locked_until', 'two_factor_secret', 'two_factor_recovery_codes',
    'two_factor_confirmed_at', 'transaction_pin', 'require_password_change',
    'theme', 'locale', 'created_by', 'updated_by', 'email_verified_at',
    'password_changed_at', 'last_login_at', 'last_login_ip', 'failed_login_attempts',
])]
#[Hidden([
    'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    'transaction_pin',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $attributes = [
        'status' => 'active',
        'failed_login_attempts' => 0,
        'theme' => 'system',
        'locale' => 'en',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && (! $this->locked_until || $this->locked_until->isPast());
    }

    public function isOwner(): bool
    {
        return $this->hasRole('Owner');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'transaction_pin' => 'hashed',
            'require_password_change' => 'boolean',
        ];
    }
}
