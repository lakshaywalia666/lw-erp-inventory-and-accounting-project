<?php

namespace App\Services\Settings;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class BusinessSettings
{
    private const CACHE_KEY = 'business.settings.all';

    /** @return array<string, mixed> */
    public function all(): array
    {
        if (! Schema::hasTable('business_settings')) {
            return $this->defaults();
        }

        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $stored = BusinessSetting::query()->get()->mapWithKeys(
                fn (BusinessSetting $setting): array => [$setting->key => $this->decode($setting)],
            )->all();

            return array_replace($this->defaults(), $stored);
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param array<string, mixed> $values */
    public function putMany(array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            $type = match (true) {
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_array($value) => 'json',
                default => 'string',
            };

            BusinessSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $type === 'json' ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value,
                    'type' => $type,
                    'group' => $this->groupFor($key),
                    'updated_by' => $userId,
                ],
            );
        }

        $this->forget();
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'application_name' => config('app.name', 'Business ERP'),
            'business_name' => config('app.name', 'Business ERP'),
            'business_address' => '',
            'business_phone' => '',
            'business_email' => '',
            'business_website' => '',
            'tax_id' => '',
            'gst_enabled' => false,
            'business_state' => '',
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_precision' => 2,
            'timezone' => 'Asia/Kolkata',
            'date_format' => 'd-m-Y',
            'financial_year_start_month' => 4,
            'invoice_prefix' => 'INV-',
            'invoice_padding' => 6,
            'invoice_template' => 'modern',
            'invoice_terms' => '',
            'invoice_footer' => '',
            'bank_information' => '',
            'upi_id' => '',
            'theme_accent' => '#4f46e5',
            'default_country_code' => '91',
            'allow_negative_stock' => false,
            'transaction_pin_enabled' => false,
        ];
    }

    private function decode(BusinessSetting $setting): mixed
    {
        return match ($setting->type) {
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $setting->value,
            'json' => json_decode((string) $setting->value, true, flags: JSON_THROW_ON_ERROR),
            default => $setting->value,
        };
    }

    private function groupFor(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'invoice_') => 'invoice',
            str_starts_with($key, 'theme_') => 'appearance',
            str_contains($key, 'tax') || str_contains($key, 'gst') => 'tax',
            str_contains($key, 'bank') || str_contains($key, 'upi') => 'payment',
            default => 'general',
        };
    }
}
