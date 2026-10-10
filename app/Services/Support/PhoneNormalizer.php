<?php

namespace App\Services\Support;

class PhoneNormalizer
{
    public function normalize(?string $phone, string $defaultCountryCode = '91'): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (! $digits) {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            $digits = $defaultCountryCode.$digits;
        }

        return $digits;
    }
}
