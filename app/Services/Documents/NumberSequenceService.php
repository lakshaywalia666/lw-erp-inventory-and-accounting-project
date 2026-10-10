<?php

namespace App\Services\Documents;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;

class NumberSequenceService
{
    public function next(
        string $documentType,
        ?int $financialYearId,
        string $prefix,
        int $padding = 6,
        string $suffix = '',
        bool $resetEachYear = true,
    ): string {
        return DB::transaction(function () use ($documentType, $financialYearId, $prefix, $padding, $suffix, $resetEachYear): string {
            NumberSequence::query()->firstOrCreate(
                ['document_type' => $documentType, 'financial_year_id' => $financialYearId],
                [
                    'prefix' => $prefix,
                    'suffix' => $suffix,
                    'next_number' => 1,
                    'padding' => $padding,
                    'reset_each_year' => $resetEachYear,
                ],
            );
            $sequence = NumberSequence::query()
                ->where('document_type', $documentType)
                ->where('financial_year_id', $financialYearId)
                ->lockForUpdate()->firstOrFail();
            $number = $sequence->next_number;
            $sequence->increment('next_number');

            return $sequence->prefix.str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT).$sequence->suffix;
        }, 5);
    }

    public function preview(string $documentType, ?int $financialYearId): ?string
    {
        $sequence = NumberSequence::query()->where('document_type', $documentType)
            ->where('financial_year_id', $financialYearId)->first();

        return $sequence
            ? $sequence->prefix.str_pad((string) $sequence->next_number, $sequence->padding, '0', STR_PAD_LEFT).$sequence->suffix
            : null;
    }
}
