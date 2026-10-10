<x-layouts.app title="Dashboard" heading="Dashboard" subheading="Sales, purchases, inventory, expenses, and balances.">
    <div class="mb-5 flex flex-wrap gap-3">
        @can('invoices.create')<x-button :href="route('invoices.create')">+ Make bill</x-button>@endcan
        @can('payments.create')<x-button variant="secondary" :href="route('payments.create')">+ Receive money</x-button>@endcan
        @can('customers.create')<x-button variant="secondary" :href="route('customers.create')">+ Customer</x-button>@endcan
        @can('products.create')<x-button variant="secondary" :href="route('products.create')">+ Product</x-button>@endcan
        @can('quotations.create')<x-button variant="secondary" :href="route('quotations.create')">+ Quotation</x-button>@endcan
        @can('purchases.create')<x-button variant="secondary" :href="route('purchases.create')">+ Purchase</x-button>@endcan
        @can('expenses.create')<x-button variant="secondary" :href="route('expenses.create')">+ Expense</x-button>@endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-card><p class="text-sm font-medium text-slate-500">Sales today</p><p class="mt-3 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $todaySales, 2) }}</p><a href="{{ route('invoices.index') }}" class="mt-2 inline-block text-xs font-semibold" style="color:var(--accent)">View bills →</a></x-card>
        <x-card><p class="text-sm font-medium text-slate-500">Money received today</p><p class="mt-3 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $todayCollections, 2) }}</p><a href="{{ route('payments.index') }}" class="mt-2 inline-block text-xs font-semibold" style="color:var(--accent)">View receipts →</a></x-card>
        <x-card><p class="text-sm font-medium text-slate-500">Customer amount due</p><p class="mt-3 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $totalReceivables, 2) }}</p><p class="mt-2 text-xs text-slate-500">{{ $openInvoices }} open bill(s)</p></x-card>
        <x-card><p class="text-sm font-medium text-slate-500">Low-stock products</p><p class="mt-3 text-2xl font-semibold">{{ number_format($lowStockCount) }}</p><a href="{{ route('products.index') }}" class="mt-2 inline-block text-xs font-semibold" style="color:var(--accent)">View products →</a></x-card>
    </div>

    <x-card class="mt-6" title="Recent bills">
        <div class="table-shell"><table class="data-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th class="text-right">Total</th><th class="text-right">Due</th><th>Status</th></tr></thead><tbody>@foreach($recentInvoices as $invoice)<tr><td><a class="font-semibold hover:underline" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number ?: 'Draft' }}</a></td><td><a class="hover:underline" href="{{ route('customers.show', $invoice->customer) }}">{{ $invoice->customer_name }}</a></td><td>{{ $invoice->invoice_date->format($business['date_format']) }}</td><td class="text-right">{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->grand_total, 2) }}</td><td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->balance_due, 2) }}</td><td><x-badge>{{ str($invoice->status)->replace('_', ' ')->headline() }}</x-badge></td></tr>@endforeach @if($recentInvoices->isEmpty())<tr><td colspan="6" class="text-center text-slate-500">No bills yet.</td></tr>@endif</tbody></table></div>
    </x-card>
</x-layouts.app>
