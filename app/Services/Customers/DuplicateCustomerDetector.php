<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DuplicateCustomerDetector
{
    public function __construct(
        private readonly PhoneNormalizer $phones,
        private readonly BusinessSettings $settings,
    ) {}

    /** @return Collection<int, array{customer: Customer, reasons: list<string>}> */
    public function detect(array $attributes, ?Customer $ignore = null): Collection
    {
        $phone = $this->phones->normalize($attributes['primary_phone'] ?? null, (string) $this->settings->get('default_country_code', '91'));
        $secondary = $this->phones->normalize($attributes['secondary_phone'] ?? null, (string) $this->settings->get('default_country_code', '91'));
        $email = Str::lower(trim((string) ($attributes['email'] ?? '')));
        $taxId = Str::upper(preg_replace('/\s+/', '', (string) ($attributes['tax_id'] ?? '')));
        $name = Str::lower(trim((string) ($attributes['name'] ?? '')));

        $candidates = Customer::query()->whereNull('merged_into_id')
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->where(function ($query) use ($phone, $secondary, $email, $taxId, $name): void {
                if ($phone || $secondary) {
                    $values = array_values(array_filter([$phone, $secondary]));
                    $query->orWhereIn('primary_phone_normalized', $values)
                        ->orWhereIn('secondary_phone_normalized', $values);
                }
                if ($email !== '') {
                    $query->orWhereRaw('LOWER(email) = ?', [$email]);
                }
                if ($taxId !== '') {
                    $query->orWhereRaw('UPPER(tax_id) = ?', [$taxId]);
                }
                if ($name !== '') {
                    $query->orWhere('name', 'like', '%'.Str::before($name, ' ').'%');
                }
            })->limit(50)->get();

        return $candidates->map(function (Customer $candidate) use ($phone, $secondary, $email, $taxId, $name): array {
            $reasons = [];
            $candidatePhones = array_filter([$candidate->primary_phone_normalized, $candidate->secondary_phone_normalized]);
            if (($phone && in_array($phone, $candidatePhones, true)) || ($secondary && in_array($secondary, $candidatePhones, true))) {
                $reasons[] = 'Matching phone';
            }
            if ($email !== '' && Str::lower((string) $candidate->email) === $email) {
                $reasons[] = 'Matching email';
            }
            if ($taxId !== '' && Str::upper((string) $candidate->tax_id) === $taxId) {
                $reasons[] = 'Matching tax ID';
            }
            $candidateName = Str::lower($candidate->name);
            $maxLength = max(strlen($name), strlen($candidateName));
            if ($name !== '' && ($name === $candidateName || ($maxLength > 0 && levenshtein($name, $candidateName) / $maxLength <= 0.3))) {
                $reasons[] = $name === $candidateName ? 'Matching name' : 'Similar name';
            }

            return ['customer' => $candidate, 'reasons' => array_values(array_unique($reasons))];
        })->filter(fn (array $match): bool => $match['reasons'] !== [])->values();
    }
}
