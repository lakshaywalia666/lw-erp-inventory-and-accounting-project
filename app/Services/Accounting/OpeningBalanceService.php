<?php

namespace App\Services\Accounting;

use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\StockMovement;
use App\Models\Supplier;
use Brick\Math\BigDecimal;

class OpeningBalanceService
{
    public function __construct(private readonly JournalService $journals, private readonly AccountResolver $accounts) {}

    public function customer(Customer $customer, int $userId): void
    {
        $amount = BigDecimal::of($customer->opening_balance)->toScale(2);
        if ($amount->isZero()) {
            return;
        }
        $debit = $customer->opening_balance_type === 'debit';
        $this->journals->post($this->date(), 'OPEN-'.$customer->customer_code, $customer, 'opening', 'Customer opening balance', [
            ['account_id' => $this->accounts->role('accounts_receivable')->id, 'customer_id' => $customer->id, 'debit' => $debit ? (string) $amount : 0, 'credit' => $debit ? 0 : (string) $amount],
            ['account_id' => $this->accounts->role('opening_balance')->id, 'debit' => $debit ? 0 : (string) $amount, 'credit' => $debit ? (string) $amount : 0],
        ], $userId);
    }

    public function supplier(Supplier $supplier, int $userId): void
    {
        $amount = BigDecimal::of($supplier->opening_balance)->toScale(2);
        if ($amount->isZero()) {
            return;
        }
        $credit = $supplier->opening_balance_type === 'credit';
        $this->journals->post($this->date(), 'OPEN-'.$supplier->supplier_code, $supplier, 'opening', 'Supplier opening balance', [
            ['account_id' => $this->accounts->role('accounts_payable')->id, 'supplier_id' => $supplier->id, 'debit' => $credit ? 0 : (string) $amount, 'credit' => $credit ? (string) $amount : 0],
            ['account_id' => $this->accounts->role('opening_balance')->id, 'debit' => $credit ? (string) $amount : 0, 'credit' => $credit ? 0 : (string) $amount],
        ], $userId);
    }

    public function inventory(StockMovement $movement, int $userId): void
    {
        $value = BigDecimal::of($movement->value_change)->toScale(2);
        if (! $value->isPositive()) {
            return;
        }
        $this->journals->post($this->date(), $movement->reference, $movement, 'opening', 'Inventory opening balance', [
            ['account_id' => $this->accounts->role('inventory')->id, 'debit' => (string) $value, 'credit' => 0],
            ['account_id' => $this->accounts->role('opening_balance')->id, 'debit' => 0, 'credit' => (string) $value],
        ], $userId);
    }

    public function inventoryAdjustment(StockMovement $movement, int $userId): void
    {
        $value = BigDecimal::of($movement->value_change)->toScale(2);
        if ($value->isZero()) {
            return;
        }
        $increase = $value->isPositive();
        $amount = $value->abs();
        $this->journals->post(now()->toDateString(), $movement->reference, $movement, 'primary', 'Inventory adjustment: '.$movement->reason, [
            ['account_id' => $this->accounts->role('inventory')->id, 'debit' => $increase ? (string) $amount : 0, 'credit' => $increase ? 0 : (string) $amount],
            ['account_id' => $this->accounts->role('inventory_adjustment')->id, 'debit' => $increase ? 0 : (string) $amount, 'credit' => $increase ? (string) $amount : 0],
        ], $userId);
    }

    private function date(): string
    {
        return FinancialYear::query()->where('is_current', true)->firstOrFail()->starts_on->toDateString();
    }
}
