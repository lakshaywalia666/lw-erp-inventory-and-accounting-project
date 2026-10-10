<?php

namespace App\Http\Requests\Products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('product') ? 'products.edit' : 'products.create') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => $this->filled('sku') ? strtoupper(trim((string) $this->input('sku'))) : null,
            'barcode' => $this->filled('barcode') ? trim((string) $this->input('barcode')) : null,
            'track_inventory' => $this->input('type') === 'service' ? false : $this->boolean('track_inventory'),
            'allow_batches' => $this->boolean('allow_batches'),
        ]);
    }

    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'type' => ['required', Rule::in(['product', 'service'])],
            'name' => ['required', 'string', 'max:190'],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->ignore($product)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'mrp' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'tax_rate_id' => ['nullable', 'integer', 'exists:tax_rates,id'],
            'hsn_sac' => ['nullable', 'string', 'max:30'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'maximum_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'default_location' => ['nullable', 'string', 'max:120'],
            'track_inventory' => ['boolean'],
            'allow_batches' => ['boolean'],
            'description' => ['nullable', 'string', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'opening_stock' => [$product ? 'nullable' : 'required', 'numeric', 'min:0'],
            'opening_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'opening_unit_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->input('type') === 'product' && $this->boolean('track_inventory') && (float) $this->input('opening_stock', 0) > 0 && ! $this->filled('opening_location_id')) {
                $validator->errors()->add('opening_location_id', 'Choose a location for opening stock.');
            }
        }];
    }
}
