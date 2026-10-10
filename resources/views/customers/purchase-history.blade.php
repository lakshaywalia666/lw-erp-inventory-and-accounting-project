<x-layouts.app :title="$customer->name.' sales and bills'" heading="Customer sales & old bills" :subheading="$customer->customer_code.' · '.$customer->name.' · '.$customer->primary_phone">
    <div class="mb-5 flex flex-wrap gap-3">
        @can('invoices.create')<x-button :href="route('invoices.create', ['customer' => $customer->ulid])">+ Make bill</x-button>@endcan
        <x-button variant="secondary" :href="route('customers.show', $customer)">Customer profile</x-button>
        @can('accounting.view')<x-button variant="secondary" :href="route('accounting.customers.ledger', [$customer, 'from' => '1900-01-01', 'to' => now()->toDateString()])">Full ledger</x-button>@endcan
        @can('customers.export')<x-button variant="secondary" :href="route('customers.complete-export', [$customer, 'from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null])">Download Excel</x-button>@endcan
    </div>

    <x-card title="Time frame" subtitle="Leave both dates blank for the customer’s full history.">
        <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-input name="from" label="From date" type="date" :value="$filters['from'] ?? ''"/>
            <x-input name="to" label="To date" type="date" :value="$filters['to'] ?? ''"/>
            <x-input name="search" label="Item search" :value="$search" placeholder="Product name or SKU"/>
            <div class="flex items-end gap-2"><x-button type="submit">Apply</x-button><x-button variant="ghost" :href="route('customers.purchase-history', $customer)">All time</x-button></div>
        </form>
    </x-card>

    <div class="my-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-card><p class="text-sm text-slate-500">Bills</p><p class="mt-2 text-2xl font-semibold">{{ $summary['bills'] }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Item lines</p><p class="mt-2 text-2xl font-semibold">{{ $summary['item_lines'] }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Net quantity sent</p><p class="mt-2 text-2xl font-semibold">{{ rtrim(rtrim(number_format($summary['net_quantity'], 4, '.', ''), '0'), '.') }}</p><p class="mt-1 text-xs text-slate-500">Sold {{ rtrim(rtrim(number_format($summary['quantity_sold'], 4, '.', ''), '0'), '.') }} · Returned {{ rtrim(rtrim(number_format($summary['quantity_returned'], 4, '.', ''), '0'), '.') }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Tax charged</p><p class="mt-2 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format($summary['tax'], 2) }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Billed amount</p><p class="mt-2 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format($summary['billed'], 2) }}</p></x-card>
    </div>

    <div class="mb-6">
        <x-card title="Old bills / invoices" subtitle="Every generated bill stays here. Open any bill to see its products, quantities, rate, tax, payments, and remaining balance.">
            @if($bills->count())
                <div class="table-shell">
                    <table class="data-table min-w-[900px]">
                        <thead><tr><th>Date</th><th>Invoice</th><th class="text-right">Items</th><th class="text-right">Bill total</th><th class="text-right">Paid</th><th class="text-right">Balance</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            @foreach($bills as $bill)
                                @php($billTone = match($bill->status) {'paid' => 'green', 'confirmed', 'partially_paid' => 'blue', 'overdue', 'partially_returned' => 'amber', 'cancelled', 'returned' => 'red', default => 'slate'})
                                <tr>
                                    <td class="whitespace-nowrap">{{ $bill->invoice_date->format($business['date_format']) }}</td>
                                    <td><a class="font-semibold hover:underline" href="{{ route('invoices.show', $bill) }}">{{ $bill->invoice_number }}</a></td>
                                    <td class="text-right">{{ $bill->items_count }}</td>
                                    <td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $bill->grand_total, 2) }}</td>
                                    <td class="text-right text-emerald-700 dark:text-emerald-300">{{ $business['currency_symbol'] }}{{ number_format((float) $bill->amount_paid, 2) }}</td>
                                    <td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $bill->balance_due, 2) }}</td>
                                    <td><x-badge :tone="$billTone">{{ str($bill->status)->replace('_', ' ')->headline() }}</x-badge></td>
                                    <td><div class="flex flex-wrap gap-2"><a class="font-semibold text-indigo-700 hover:underline dark:text-indigo-300" href="{{ route('invoices.show', $bill) }}">View bill</a><span class="text-slate-300 dark:text-slate-700">·</span><a class="font-semibold hover:underline" target="_blank" rel="noopener" href="{{ route('invoices.pdf', $bill) }}">PDF</a></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-5">{{ $bills->links() }}</div>
            @else
                <p class="rounded-xl bg-slate-50 p-5 text-sm text-slate-500 dark:bg-slate-950">No generated bills in this time frame.</p>
            @endif
        </x-card>
    </div>

    @if(count($breakdown))
        <div class="mb-6" x-data="customerProductBreakdown">
            <script type="application/json" data-breakdown-data>@json(['categories' => $breakdown], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>
            <x-card title="Products and categories" subtitle="Switch categories to see exactly what this customer bought, how many were sent, and the value over the selected time frame.">
                <div class="flex gap-2 overflow-x-auto border-b border-slate-200 pb-3 dark:border-slate-800">
                    <template x-for="category in categories" :key="category.key">
                        <button type="button" class="shrink-0 rounded-xl px-4 py-2 text-sm font-semibold transition" :class="active === category.key ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300'" @click="active = category.key">
                            <span x-text="category.name"></span><span class="ml-2 opacity-75" x-text="'· ' + number(category.net)"></span>
                        </button>
                    </template>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <template x-for="product in activeProducts()" :key="product.name + (product.sku || '')">
                        <article class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950">
                            <div class="flex items-start justify-between gap-3"><div><h3 class="font-semibold" x-text="product.name"></h3><p class="mt-1 text-xs text-slate-500" x-text="product.sku || 'No SKU' "></p></div><span class="rounded-full bg-indigo-100 px-2 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200" x-text="product.category"></span></div>
                            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm"><div><dt class="text-slate-500">Sold</dt><dd class="font-semibold" x-text="number(product.sold)"></dd></div><div><dt class="text-slate-500">Returned</dt><dd class="font-semibold" x-text="number(product.returned)"></dd></div><div><dt class="text-slate-500">Net sent</dt><dd class="font-semibold" x-text="number(product.net)"></dd></div><div><dt class="text-slate-500">Billed</dt><dd class="font-semibold" x-text="'{{ $business['currency_symbol'] }}' + money(product.billed)"></dd></div></dl>
                        </article>
                    </template>
                </div>
            </x-card>
        </div>
    @endif

    @if($items->count())
        <div class="table-shell">
            <table class="data-table">
                <thead><tr><th>Date / Bill</th><th>Item</th><th class="text-right">Sold</th><th class="text-right">Returned</th><th class="text-right">Net sent</th><th class="text-right">Rate</th><th class="text-right">Tax</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                @foreach($items as $item)
                    @php($returnedQuantity = (float) ($item->returned_quantity ?? 0))
                    <tr>
                        <td><a class="font-semibold hover:underline" href="{{ route('invoices.show', $item->invoice) }}">{{ $item->invoice->invoice_number }}</a><div class="text-xs text-slate-500">{{ $item->invoice->invoice_date->format($business['date_format']) }} · <a class="hover:underline" target="_blank" rel="noopener" href="{{ route('invoices.pdf', $item->invoice) }}">PDF</a></div></td>
                        <td><p class="font-semibold">{{ $item->description }}</p><p class="text-xs text-slate-500">{{ collect([$item->sku, $item->hsn_sac ? 'HSN/SAC '.$item->hsn_sac : null])->filter()->join(' · ') }}</p></td>
                        <td class="text-right">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
                        <td class="text-right">{{ rtrim(rtrim(number_format($returnedQuantity, 4, '.', ''), '0'), '.') }}</td>
                        <td class="text-right font-semibold">{{ rtrim(rtrim(number_format((float) $item->quantity - $returnedQuantity, 4, '.', ''), '0'), '.') }}</td>
                        <td class="text-right">{{ $business['currency_symbol'] }}{{ number_format((float) $item->rate, 2) }}</td>
                        <td class="text-right">{{ rtrim(rtrim($item->tax_rate, '0'), '.') }}%<div class="text-xs text-slate-500">{{ $business['currency_symbol'] }}{{ number_format((float) $item->tax_amount, 2) }}</div></td>
                        <td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $items->links() }}</div>
    @else
        <x-empty-state title="No sold items found" message="This customer has no confirmed bill items in the selected time frame."/>
    @endif
</x-layouts.app>
