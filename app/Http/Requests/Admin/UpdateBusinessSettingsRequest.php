<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBusinessSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.edit') === true;
    }

    public function rules(): array
    {
        return [
            'application_name' => ['required', 'string', 'max:100'],
            'business_name' => ['required', 'string', 'max:150'],
            'business_address' => ['nullable', 'string', 'max:2000'],
            'business_phone' => ['nullable', 'string', 'max:32'],
            'business_email' => ['nullable', 'email:rfc', 'max:190'],
            'business_website' => ['nullable', 'url:http,https', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'gst_enabled' => ['nullable', 'boolean'],
            'business_state' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['required', 'string', 'size:3'],
            'currency_symbol' => ['required', 'string', 'max:8'],
            'currency_precision' => ['required', 'integer', 'between:0,4'],
            'timezone' => ['required', 'timezone:all'],
            'date_format' => ['required', Rule::in(['d-m-Y', 'd/m/Y', 'Y-m-d'])],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'invoice_prefix' => ['required', 'string', 'max:40'],
            'invoice_padding' => ['required', 'integer', 'between:3,12'],
            'invoice_template' => ['required', Rule::in(['modern', 'classic', 'compact', 'professional', 'minimal'])],
            'invoice_terms' => ['nullable', 'string', 'max:5000'],
            'invoice_footer' => ['nullable', 'string', 'max:1000'],
            'bank_information' => ['nullable', 'string', 'max:2000'],
            'upi_id' => ['nullable', 'string', 'max:100'],
            'theme_accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'default_country_code' => ['required', 'digits_between:1,4'],
            'allow_negative_stock' => ['nullable', 'boolean'],
            'transaction_pin_enabled' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'favicon' => ['nullable', 'image', 'mimes:png,ico', 'max:512'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'stamp' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'upi_qr' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }
}
