<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CustomerLedgerService
{
    public function configuredOpening(Customer $customer): float
    {
        $hasOpeningJournal = JournalEntry::query()
            ->where('source_type', $customer->getMorphClass())
            ->where('source_id', $customer->id)
            ->where('posting_type', 'opening')
            ->exists();

        return $hasOpeningJournal
            ? 0.0
            : (float) $customer->opening_balance * ($customer->opening_balance_type === 'credit' ? -1 : 1);
    }

    /** @return Collection<int, JournalLine> */
    public function visibleLines(Customer $customer): Collection
    {
        return JournalLine::query()
            ->with([
                'account',
                'journalEntry.source' => function (MorphTo $morphTo): void {
                    $morphTo->morphWith([
                        Invoice::class => ['items'],
                        SalesReturn::class => ['items'],
                    ]);
                },
            ])
            ->where('customer_id', $customer->id)
            ->get()
            ->filter(fn (JournalLine $line): bool => $this->isVisible($line))
            ->groupBy('journal_entry_id')
            ->map(function (Collection $lines): JournalLine {
                $line = $lines->first();
                if ($lines->count() > 1) {
                    $line->setAttribute('debit', number_format((float) $lines->sum('debit'), 2, '.', ''));
                    $line->setAttribute('credit', number_format((float) $lines->sum('credit'), 2, '.', ''));
                }

                return $line;
            })
            ->sortBy(fn (JournalLine $line) => $line->journalEntry->entry_date->format('Y-m-d').str_pad((string) $line->id, 12, '0', STR_PAD_LEFT))
            ->values();
    }

    public function balance(Customer $customer): float
    {
        return $this->configuredOpening($customer) + (float) $this->visibleLines($customer)
            ->sum(fn (JournalLine $line): float => (float) $line->debit - (float) $line->credit);
    }

    /** @return array<string, mixed> */
    public function present(JournalLine $line, float &$balance): array
    {
        $balance = round($balance + (float) $line->debit - (float) $line->credit, 2);
        $entry = $line->journalEntry;
        $source = $entry->source;
        $products = [];
        $deleteUrl = null;
        $deleteKind = null;
        $deleteHint = null;

        if ($source instanceof Invoice) {
            $items = $source->items;
            $products = $items->map(fn ($item): array => [
                'sku' => $item->sku ?: 'NO SKU',
                'quantity' => $this->quantity($item->quantity),
                'name' => $item->description,
                'rate' => (float) $item->rate,
                'amount' => $this->gross($item->quantity, $item->rate),
            ])->values()->all();
            $sku = $items->pluck('sku')->filter()->unique()->join(', ') ?: 'NO SKU';
            $particulars = 'Sold '.$items->map(
                fn ($item): string => $this->quantity($item->quantity).' × '.number_format((float) $item->rate, 2, '.', '').' = '.number_format($this->gross($item->quantity, $item->rate), 2, '.', ''),
            )->join(', ');
            $transaction = 'Sale';
            $reference = $source->invoice_number;
            $url = route('invoices.show', $source);
            $deleteKind = 'bill';
            if (in_array($source->status, ['confirmed', 'overdue', 'partially_paid', 'paid'], true)) {
                $deleteUrl = route('invoices.cancel', $source);
            } else {
                $deleteHint = 'Bills with sales returns cannot be deleted.';
            }
        } elseif ($source instanceof Payment) {
            $sku = 'PAYMENT';
            $particulars = 'Money received'.($source->reference ? ' · '.$source->reference : '');
            $transaction = 'Money received';
            $reference = $source->receipt_number;
            $url = route('payments.show', $source);
            $deleteUrl = route('payments.cancel', $source);
            $deleteKind = 'payment';
        } elseif ($source instanceof SalesReturn) {
            $products = $source->items->map(fn ($item): array => [
                'sku' => 'RETURN',
                'quantity' => $this->quantity($item->quantity),
                'name' => $item->description,
                'rate' => (float) $item->rate,
                'amount' => $this->gross($item->quantity, $item->rate),
            ])->values()->all();
            $sku = 'RETURN';
            $particulars = 'Returned '.$source->items->map(
                fn ($item): string => $this->quantity($item->quantity).' × '.number_format((float) $item->rate, 2, '.', '').' = '.number_format($this->gross($item->quantity, $item->rate), 2, '.', ''),
            )->join(', ');
            $transaction = 'Sales return';
            $reference = $source->return_number;
            $url = null;
        } elseif ($source instanceof Customer && $entry->posting_type === 'opening') {
            $sku = 'OPENING';
            $particulars = 'Opening customer balance';
            $transaction = 'Opening balance';
            $reference = 'Opening';
            $url = null;
        } else {
            $sku = 'ENTRY';
            $particulars = $entry->description;
            $transaction = Str::headline(class_basename($entry->source_type ?: 'Account entry'));
            $reference = $entry->reference ?: $entry->entry_number;
            $url = null;
        }

        return [
            'entry' => $entry,
            'date' => $entry->entry_date,
            'sku' => $sku,
            'transaction' => $transaction,
            'reference' => $reference,
            'particulars' => $particulars,
            'products' => $products,
            'debit' => (float) $line->debit,
            'credit' => (float) $line->credit,
            'balance' => $balance,
            'outstanding' => max(0.0, $balance),
            'advance' => max(0.0, -$balance),
            'url' => $url,
            'delete_url' => $deleteUrl,
            'delete_kind' => $deleteKind,
            'delete_hint' => $deleteHint,
        ];
    }

    private function isVisible(JournalLine $line): bool
    {
        $entry = $line->journalEntry;
        if ($entry->posting_type === 'reversal') {
            return false;
        }

        $source = $entry->source;

        return ! (($source instanceof Invoice || $source instanceof Payment) && $source->status === 'cancelled');
    }

    private function quantity(string|int|float $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.');
    }

    private function gross(string|int|float $quantity, string|int|float $rate): float
    {
        return BigDecimal::of($quantity)->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp)->toFloat();
    }
}
