<?php

namespace App\Services\Accounting;

use App\Models\Account;
use Illuminate\Validation\ValidationException;

class AccountResolver
{
    /** @var array<string, Account> */
    private array $resolved = [];

    public function role(string $systemRole): Account
    {
        if (! isset($this->resolved[$systemRole])) {
            $account = Account::query()->where('system_role', $systemRole)->where('is_active', true)->first();
            if (! $account) {
                throw ValidationException::withMessages(['accounting' => "Required account mapping [{$systemRole}] is missing or inactive."]);
            }
            $this->resolved[$systemRole] = $account;
        }

        return $this->resolved[$systemRole];
    }
}
