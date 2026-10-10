<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\PeriodLock;
use App\Services\Documents\NumberSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalService
{
    public function __construct(private readonly NumberSequenceService $sequences) {}

    /**
     * @param  list<array{account_id:int,debit?:string|int|float,credit?:string|int|float,customer_id?:int|null,supplier_id?:int|null,description?:string|null}>  $lines
     */
    public function post(
        string $date,
        ?string $reference,
        ?Model $source,
        string $postingType,
        string $description,
        array $lines,
        int $userId,
    ): JournalEntry {
        $year = $this->openFinancialYear($date);
        [$normalized, $debits, $credits] = $this->normalizeLines($lines);
        if (! $debits->isEqualTo($credits) || $debits->isZero()) {
            throw ValidationException::withMessages([
                'journal' => "Journal is not balanced. Debits {$debits}; credits {$credits}.",
            ]);
        }

        return DB::transaction(function () use ($date, $reference, $source, $postingType, $description, $normalized, $userId, $year): JournalEntry {
            $entry = JournalEntry::query()->create([
                'entry_number' => $this->sequences->next('journal', $year->id, 'JV-', 8),
                'entry_date' => $date,
                'financial_year_id' => $year->id,
                'reference' => $reference,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'posting_type' => $postingType,
                'description' => $description,
                'status' => 'posted',
                'created_by' => $userId,
            ]);
            $entry->lines()->createMany($normalized);

            return $entry->load('lines.account');
        }, 5);
    }

    public function reverse(JournalEntry $entry, string $date, int $userId, string $reason, ?Model $source = null): JournalEntry
    {
        if ($entry->status !== 'posted') {
            throw ValidationException::withMessages(['journal' => 'Only a posted journal can be reversed.']);
        }
        $entry->load('lines');
        $reverse = $this->post(
            $date, 'REV-'.$entry->entry_number, $source ?? $entry, 'reversal',
            'Reversal: '.$reason,
            $entry->lines->map(fn ($line): array => [
                'account_id' => $line->account_id,
                'customer_id' => $line->customer_id,
                'supplier_id' => $line->supplier_id,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'description' => 'Reversal of '.$entry->entry_number,
            ])->all(),
            $userId,
        );
        $entry->forceFill(['status' => 'reversed', 'reversed_entry_id' => $reverse->id])->save();

        return $reverse;
    }

    public function openFinancialYear(string $date): FinancialYear
    {
        $year = FinancialYear::query()->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();
        if (! $year || $year->status !== 'open') {
            throw ValidationException::withMessages(['date' => 'The transaction date is outside an open financial year.']);
        }
        $locked = PeriodLock::query()->where('financial_year_id', $year->id)->whereNull('reopened_at')->whereDate('locked_through', '>=', $date)->exists();
        if ($locked) {
            throw ValidationException::withMessages(['date' => 'The selected accounting period is locked.']);
        }

        return $year;
    }

    private function normalizeLines(array $lines): array
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['journal' => 'A journal requires at least two lines.']);
        }
        $debits = BigDecimal::zero()->toScale(2);
        $credits = BigDecimal::zero()->toScale(2);
        $normalized = [];
        foreach ($lines as $index => $line) {
            $account = Account::query()->whereKey($line['account_id'])->where('is_active', true)->first();
            if (! $account) {
                throw ValidationException::withMessages(["lines.{$index}.account_id" => 'Choose an active account.']);
            }
            $debit = BigDecimal::of($line['debit'] ?? 0)->toScale(2, RoundingMode::HalfUp);
            $credit = BigDecimal::of($line['credit'] ?? 0)->toScale(2, RoundingMode::HalfUp);
            if ($debit->isNegative() || $credit->isNegative() || ($debit->isPositive() && $credit->isPositive()) || ($debit->isZero() && $credit->isZero())) {
                throw ValidationException::withMessages(["lines.{$index}" => 'Each line must contain one positive debit or credit.']);
            }
            $debits = $debits->plus($debit);
            $credits = $credits->plus($credit);
            $normalized[] = [
                'account_id' => $account->id,
                'customer_id' => $line['customer_id'] ?? null,
                'supplier_id' => $line['supplier_id'] ?? null,
                'debit' => (string) $debit,
                'credit' => (string) $credit,
                'description' => $line['description'] ?? null,
            ];
        }

        return [$normalized, $debits, $credits];
    }
}
