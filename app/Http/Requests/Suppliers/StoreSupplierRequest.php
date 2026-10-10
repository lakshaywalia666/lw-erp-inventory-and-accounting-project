<?php

namespace App\Http\Requests\Suppliers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('supplier') ? 'suppliers.edit' : 'suppliers.create') === true;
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
            'company_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'opening_balance_type' => ['required', Rule::in(['debit', 'credit'])],
            'credit_period_days' => ['required', 'integer', 'between:0,3650'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['active', 'on_hold', 'blocked'])],
        ];
    }
}
