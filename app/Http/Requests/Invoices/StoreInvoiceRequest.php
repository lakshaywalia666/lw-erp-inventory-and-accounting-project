<?php

namespace App\Http\Requests\Invoices;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('invoice') ? 'invoices.edit' : 'invoices.create') === true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'reference' => ['nullable', 'string', 'max:150'],
            'billing_address' => ['nullable', 'string', 'max:2000'],
            'shipping_address' => ['nullable', 'string', 'max:2000'],
            'supply_state' => ['nullable', 'string', 'max:100'],
            'tax_mode' => ['nullable', Rule::in(['standard', 'intra', 'inter', 'none'])],
            'invoice_discount_type' => ['nullable', Rule::in(['percentage', 'flat'])],
            'invoice_discount_value' => ['nullable', 'numeric', 'min:0'],
            'shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'submission_token' => [$this->route('invoice') ? 'nullable' : 'required', 'uuid'],
            'round_off' => ['nullable', 'numeric', 'between:-99.99,99.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'action' => ['required', Rule::in(['draft', 'confirm'])],
            'charges' => ['nullable', 'array', 'max:50'],
            'charges.*.label' => ['required', 'string', 'max:120'],
            'charges.*.amount' => ['required', 'numeric', 'gt:0'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.stock_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.rate' => ['required', 'numeric', 'min:0'],
            'items.*.discount_type' => ['nullable', Rule::in(['percentage', 'flat'])],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required', 'numeric', 'between:0,100'],
            'items.*.tax_inclusive' => ['required', 'boolean'],
        ];
    }
}
