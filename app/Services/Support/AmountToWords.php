<?php

namespace App\Services\Support;

use NumberFormatter;

class AmountToWords
{
    public function convert(string|int|float $amount, string $currency = 'INR'): string
    {
        $value = round((float) $amount, 2);
        $whole = (int) floor($value);
        $fraction = (int) round(($value - $whole) * 100);
        $formatter = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
        $major = ucfirst((string) $formatter->format($whole));
        $labels = match (strtoupper($currency)) {
            'INR' => ['rupees', 'paise'],
            'USD' => ['dollars', 'cents'],
            'EUR' => ['euros', 'cents'],
            'GBP' => ['pounds', 'pence'],
            default => [strtolower($currency), 'minor units'],
        };
        $words = $major.' '.$labels[0];
        if ($fraction > 0) {
            $words .= ' and '.$formatter->format($fraction).' '.$labels[1];
        }

        return $words.' only';
    }
}
