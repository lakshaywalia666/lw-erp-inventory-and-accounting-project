<?php

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.create') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => $this->filled('email') ? strtolower(trim((string) $this->input('email'))) : null,
            'tax_id' => $this->filled('tax_id') ? strtoupper(preg_replace('/\s+/', '', (string) $this->input('tax_id'))) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:190'],
            'primary_phone' => ['required', 'string', 'max:32'],
            'secondary_phone' => ['nullable', 'string', 'max:32', 'different:primary_phone'],
            'whatsapp_number' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'company_name' => ['nullable', 'string', 'max:190'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:80'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'opening_balance_type' => ['required', Rule::in(['debit', 'credit'])],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['active', 'on_hold', 'blocked'])],
            'tags' => ['nullable', 'string', 'max:1000'],
            'duplicate_override' => ['nullable', 'boolean'],
            'billing_line_1' => ['nullable', 'string', 'max:255'],
            'billing_line_2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['nullable', 'string', 'max:100'],
            'billing_state' => ['nullable', 'string', 'max:100'],
            'billing_country' => ['nullable', 'string', 'max:100'],
            'billing_postal_code' => ['nullable', 'string', 'max:20'],
            'shipping_same' => ['nullable', 'boolean'],
            'shipping_line_1' => ['nullable', 'string', 'max:255'],
            'shipping_line_2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_state' => ['nullable', 'string', 'max:100'],
            'shipping_country' => ['nullable', 'string', 'max:100'],
            'shipping_postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
