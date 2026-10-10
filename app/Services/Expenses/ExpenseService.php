<?php

namespace App\Services\Expenses;

use App\Models\BankAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Documents\NumberSequenceService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly NumberSequenceService $sequences,
        private readonly AccountResolver $accounts,
    ) {}

    public function create(array $data, int $userId): Expense
    {
        return DB::transaction(function () use ($data, $userId): Expense {
            $year = $this->journals->openFinancialYear($data['expense_date']);
            $category = ExpenseCategory::query()->findOrFail($data['expense_category_id']);
            $bank = BankAccount::query()->findOrFail($data['bank_account_id']);
            $amount = BigDecimal::of($data['amount'])->toScale(2);
            $tax = BigDecimal::of($data['tax_amount'] ?? 0)->toScale(2);
            $total = $amount->plus($tax);
            $expense = Expense::query()->create([
                'expense_number' => $this->sequences->next('expense', $year->id, 'EXP-', 6),
                ...$data, 'status' => 'confirmed', 'created_by' => $userId,
            ]);
            $lines = [
                ['account_id' => $category->account_id, 'debit' => (string) $amount, 'credit' => 0],
                ['account_id' => $bank->account_id, 'credit' => (string) $total, 'debit' => 0],
            ];
            if ($tax->isPositive()) {
                $lines[] = ['account_id' => $this->accounts->role('gst_input')->id, 'debit' => (string) $tax, 'credit' => 0];
            }
            $this->journals->post($data['expense_date'], $expense->expense_number, $expense, 'primary', 'Expense '.$expense->expense_number, $lines, $userId);

            return $expense;
        }, 5);
    }

    public function cancel(Expense $expense, int $userId, string $reason): Expense
    {
        return DB::transaction(function () use ($expense, $userId, $reason): Expense {
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->status !== 'confirmed') {
                throw ValidationException::withMessages(['expense' => 'Only a confirmed expense can be cancelled.']);
            }
            $entry = JournalEntry::query()->where('source_type', $expense->getMorphClass())
                ->where('source_id', $expense->id)->where('posting_type', 'primary')->firstOrFail();
            $this->journals->reverse($entry, now()->toDateString(), $userId, $reason, $expense);
            $expense->forceFill([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $userId,
                'cancellation_reason' => $reason,
            ])->save();

            return $expense->fresh();
        }, 5);
    }
}
