@php
    $editing = $invoice->exists;
    $productData = $products->map(fn ($product) => [
        'id' => $product->id,
        'name' => $product->name,
        'sku' => $product->sku,
        'barcode' => $product->barcode,
        'sale_price' => (float) $product->sale_price,
        'tax_rate' => (float) ($product->taxRate?->rate ?? 0),
        'tax_inclusive' => (bool) ($product->taxRate?->is_inclusive ?? false),
    ])->values();
    $savedRows = $invoice->exists ? $invoice->items->map(fn ($item) => [
        'product_id' => $item->product_id,
        'description' => $item->description,
        'stock_location_id' => $item->stock_location_id,
        'quantity' => $item->quantity,
        'rate' => $item->rate,
        'discount_type' => $item->discount_type,
        'discount_value' => $item->discount_value,
        'tax_rate' => $item->tax_rate,
        'tax_inclusive' => $item->tax_inclusive ? 1 : 0,
    ])->values()->all() : [];
    $initialRows = old('items', $savedRows);
    $savedCharges = $invoice->exists ? $invoice->charges->map(fn ($charge) => [
        'label' => $charge->label,
        'amount' => (float) $charge->amount,
    ])->values()->all() : [];
    if ($savedCharges === [] && $invoice->exists && (float) $invoice->additional_charge > 0) {
        $savedCharges = [['label' => 'Other charge', 'amount' => (float) $invoice->additional_charge]];
    }
    $initialTotals = [
        'charges' => old('charges', $savedCharges),
        'invoice_discount_type' => old('invoice_discount_type', $invoice->invoice_discount_type),
        'invoice_discount_value' => old('invoice_discount_value', $invoice->invoice_discount_value ?: 0),
        'shipping_charge' => old('shipping_charge', $invoice->shipping_charge ?: 0),
        'round_off' => old('round_off', $invoice->round_off ?: 0),
    ];
    $customerId = old('customer_id', $invoice->customer_id ?: $selectedCustomer?->id);
    $editorData = ['products' => $productData, 'rows' => $initialRows, 'initial' => $initialTotals];
@endphp
<x-layouts.app :title="$editing ? 'Edit invoice' : 'New invoice'" :heading="$editing ? 'Edit draft invoice' : 'Create sales invoice'" subheading="Choose a customer, add items, then review the total before posting.">
    <form method="POST" action="{{ $editing ? route('invoices.update', $invoice) : route('invoices.store') }}" class="space-y-6" x-data="invoiceEditor" @input.debounce.100ms="recalculate" @change="recalculate">
        @csrf
        @if($editing) @method('PUT') @endif
        @unless($editing)<input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">@endunless
        <script type="application/json" data-editor-data>@json($editorData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

        <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100">
            <span class="font-semibold">Quick billing:</span> 1. Choose customer &nbsp; 2. Add product and quantity &nbsp; 3. Press “Create bill & update balance”.
        </div>

        <x-card title="1. Customer and invoice details">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="md:col-span-2">
                    <x-select name="customer_id" label="Customer" required>
                        <option value="">Select a customer</option>
                        @foreach($customers as $customer)<option value="{{ $customer->id }}" @selected((string) $customerId === (string) $customer->id)>{{ $customer->customer_code }} · {{ $customer->name }} · {{ $customer->primary_phone }}</option>@endforeach
                    </x-select>
                    <p class="mt-1 text-xs text-slate-500">Not listed? <a class="font-semibold hover:underline" href="{{ route('customers.create') }}">Create customer</a> and return here.</p>
                </div>
                <x-input name="invoice_date" label="Invoice date" type="date" :value="old('invoice_date', $invoice->invoice_date?->format('Y-m-d'))" required/>
                <x-input name="due_date" label="Due date" type="date" :value="old('due_date', $invoice->due_date?->format('Y-m-d'))"/>
                <x-input name="reference" label="External reference" :value="$invoice->reference"/>
                <x-input name="supply_state" label="Place / state of supply" :value="$invoice->supply_state"/>
                <x-select name="tax_mode" label="Tax mode" x-model="taxMode">@foreach(['standard' => 'Standard tax', 'intra' => 'Intra-state CGST + SGST', 'inter' => 'Inter-state IGST', 'none' => 'No tax'] as $mode => $label)<option value="{{ $mode }}" @selected(old('tax_mode', $invoice->tax_mode ?: 'standard') === $mode)>{{ $label }}</option>@endforeach</x-select>
                <div class="md:col-span-3 grid gap-4 md:grid-cols-2"><x-textarea name="billing_address" label="Billing address" rows="3" :value="$invoice->billing_address"/><x-textarea name="shipping_address" label="Shipping address" rows="3" :value="$invoice->shipping_address"/></div>
            </div>
        </x-card>

        <x-card title="2. Add products" subtitle="Selecting a product fills its rate and tax automatically. Change only what you need.">
            <div class="mb-4 flex flex-col gap-2 sm:max-w-2xl sm:flex-row">
                <input class="field flex-1" type="text" x-model="barcode" @keydown.enter.prevent="scan" placeholder="Scan barcode and press Enter" aria-label="Barcode scanner input">
                <x-button type="button" variant="secondary" @click="scan">Add barcode</x-button>
                @can('products.create')<x-button variant="ghost" :href="route('products.create')">+ New product</x-button>@endcan
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="w-full min-w-[1380px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-950"><tr><th class="p-3">Product</th><th class="p-3">Stock location</th><th class="p-3">Description</th><th class="p-3">Qty</th><th class="p-3">Rate</th><th class="p-3">Discount</th><th class="p-3">Value</th><th class="p-3">Tax %</th><th class="p-3">Tax type</th><th class="p-3 text-right">Line total</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <template x-for="(row, index) in rows" :key="index">
                        <tr>
                            <td class="p-2"><select class="field min-w-52" :name="'items[' + index + '][product_id]'" x-model="row.product_id" @change="choose(row)" required><option value="">Choose item</option><template x-for="product in products" :key="product.id"><option :value="product.id" x-text="product.sku ? product.name + ' · ' + product.sku : product.name"></option></template></select></td>
                            <td class="p-2"><select class="field min-w-36" :name="'items[' + index + '][stock_location_id]'" x-model="row.stock_location_id"><option value="">Default</option>@foreach($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select></td>
                            <td class="p-2"><input class="field min-w-44" :name="'items[' + index + '][description]'" x-model="row.description" maxlength="500"></td>
                            <td class="p-2"><input class="field w-24" type="number" min="0.0001" step="0.0001" :name="'items[' + index + '][quantity]'" x-model.number="row.quantity" required></td>
                            <td class="p-2"><input class="field w-28" type="number" min="0" step="0.01" :name="'items[' + index + '][rate]'" x-model.number="row.rate" required></td>
                            <td class="p-2"><select class="field w-28" :name="'items[' + index + '][discount_type]'" x-model="row.discount_type"><option value="">None</option><option value="percentage">%</option><option value="flat">Amount</option></select></td>
                            <td class="p-2"><input class="field w-24" type="number" min="0" step="0.01" :name="'items[' + index + '][discount_value]'" x-model.number="row.discount_value"></td>
                            <td class="p-2"><input class="field w-24" type="number" min="0" max="100" step="0.01" :name="'items[' + index + '][tax_rate]'" x-model.number="row.tax_rate" required></td>
                            <td class="p-2"><select class="field w-32" :name="'items[' + index + '][tax_inclusive]'" x-model.number="row.tax_inclusive" required><option :value="0">Add tax</option><option :value="1">Tax included</option></select></td>
                            <td class="p-3 text-right font-semibold"><span x-text="money(lineTotal(row))"></span></td>
                            <td class="p-2"><button type="button" class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950" @click="remove(index)" aria-label="Remove item">✕</button></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
            <x-button type="button" variant="secondary" class="mt-4" @click="add">+ Add row</x-button>
        </x-card>

        <div class="grid gap-6 xl:grid-cols-3">
            <x-card title="Notes and terms" class="xl:col-span-2">
                <x-textarea name="notes" label="Customer note" rows="4">{{ old('notes', $invoice->notes) }}</x-textarea>
                <div class="mt-4"><x-textarea name="terms" label="Terms and conditions" rows="4" :value="$invoice->terms ?: ($business['invoice_terms'] ?? '')"/></div>
            </x-card>
            <x-card title="Bill total">
                <div class="space-y-4">
                    <div class="grid gap-3 sm:grid-cols-2"><x-select name="invoice_discount_type" label="Invoice discount" x-model="invoiceDiscountType"><option value="">None</option><option value="percentage">Percent</option><option value="flat">Amount</option></x-select><x-input name="invoice_discount_value" label="Discount value" type="number" min="0" step="0.01" x-model.number="invoiceDiscountValue"/></div>
                    <x-input name="shipping_charge" label="Shipping charge" type="number" min="0" step="0.01" x-model.number="shippingCharge"/>
                    <div>
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold">Extra charges</p>
                                <p class="text-xs text-slate-500">Name each charge and add as many as needed.</p>
                            </div>
                            <button type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800" @click="addCharge">+ Add charge</button>
                        </div>
                        <div class="space-y-3">
                            <template x-for="(charge, index) in charges" :key="index">
                                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_8rem_auto] sm:items-end">
                                        <label class="block text-sm font-medium">Charge for
                                            <input class="field mt-1" type="text" maxlength="120" :name="'charges[' + index + '][label]'" x-model="charge.label" placeholder="Packing, loading, installation…" required>
                                        </label>
                                        <label class="block text-sm font-medium">Amount
                                            <input class="field mt-1" type="number" min="0.01" step="0.01" :name="'charges[' + index + '][amount]'" x-model.number="charge.amount" required>
                                        </label>
                                        <button type="button" class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950" @click="removeCharge(index)" aria-label="Remove charge">✕</button>
                                    </div>
                                </div>
                            </template>
                            <p x-show="charges.length === 0" class="rounded-xl border border-dashed border-slate-300 p-3 text-center text-xs text-slate-500 dark:border-slate-700">No extra charges added.</p>
                        </div>
                    </div>
                    <x-input name="round_off" label="Round off" type="number" min="-99.99" max="99.99" step="0.01" x-model.number="roundOff"/>
                    <dl class="space-y-2 border-t border-slate-200 pt-4 text-sm dark:border-slate-800">
                        <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd x-text="@js($business['currency_symbol']) + money(totals.subtotal)"></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd x-text="'− ' + @js($business['currency_symbol']) + money(totals.discount)"></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Tax</dt><dd x-text="@js($business['currency_symbol']) + money(totals.tax)"></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Shipping</dt><dd x-text="@js($business['currency_symbol']) + money(shippingCharge)"></dd></div>
                        <template x-for="(charge, index) in charges" :key="'total-' + index">
                            <div class="flex justify-between gap-4"><dt class="truncate text-slate-500" x-text="charge.label || 'Charge'"></dt><dd x-text="@js($business['currency_symbol']) + money(charge.amount)"></dd></div>
                        </template>
                        <div class="flex justify-between text-lg font-bold"><dt>Grand total</dt><dd x-text="@js($business['currency_symbol']) + money(totals.grand)"></dd></div>
                    </dl>
                    <p class="text-xs text-slate-500">Tax is calculated separately for every item using the percentage and tax type above.</p>
                </div>
            </x-card>
        </div>

        <div class="sticky bottom-4 flex flex-wrap justify-end gap-3 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-xl backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
            <p class="mr-auto self-center text-xs text-slate-500">A draft does not affect the balance. Repeated clicks will still create only one bill.</p>
            <x-button variant="secondary" :href="$editing ? route('invoices.show', $invoice) : route('invoices.index')">Cancel</x-button>
            <x-button type="submit" variant="secondary" name="action" value="draft">Save editable draft</x-button>
            @can('invoices.confirm')<x-button type="submit" name="action" value="confirm">Create bill & update balance</x-button>@endcan
        </div>
    </form>
</x-layouts.app>
