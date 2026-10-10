<x-layouts.app title="Customer accounting" heading="Customer accounting" subheading="Simple customer balances from bills, money received, and returns.">
    <div class="mb-6 flex flex-wrap gap-3">
        @can('invoices.create')<x-button :href="route('invoices.create')">+ Make bill</x-button>@endcan
        @can('payments.create')<x-button variant="secondary" :href="route('payments.create')">Receive money</x-button>@endcan
        @can('customers.create')<x-button variant="secondary" :href="route('customers.create')">+ Customer</x-button>@endcan
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-card><p class="text-sm text-slate-500">Customers</p><p class="mt-2 text-2xl font-semibold">{{ $customerRows->count() }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Total amount due</p><p class="mt-2 text-2xl font-semibold text-amber-700 dark:text-amber-300">{{ $business['currency_symbol'] }}{{ number_format($totalDue, 2) }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Total customer credit</p><p class="mt-2 text-2xl font-semibold text-emerald-700 dark:text-emerald-300">{{ $business['currency_symbol'] }}{{ number_format($totalCredit, 2) }}</p></x-card>
    </div>

    <x-card title="Customer balances" subtitle="Outstanding is money to receive. Advance is extra money already paid by the customer.">
        @if($customerRows->isNotEmpty())
            <div class="table-shell">
                <table class="data-table">
                    <thead><tr><th>Customer</th><th>Phone</th><th class="text-right">Outstanding</th><th class="text-right">Advance payment</th><th></th></tr></thead>
                    <tbody>
                        @foreach($customerRows as $row)
                            @php($customer = $row['customer'])
                            @php($amountDue = max(0, $row['balance']))
                            @php($advance = max(0, -$row['balance']))
                            <tr>
                                <td><a class="font-semibold hover:underline" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a><p class="text-xs text-slate-500">{{ $customer->customer_code }}</p></td>
                                <td>{{ $customer->primary_phone }}</td>
                                <td class="text-right text-lg font-semibold text-amber-700 dark:text-amber-300">{{ $business['currency_symbol'] }}{{ number_format($amountDue, 2) }}</td>
                                <td class="text-right text-lg font-semibold text-emerald-700 dark:text-emerald-300">{{ $business['currency_symbol'] }}{{ number_format($advance, 2) }}</td>
                                <td><div class="flex flex-wrap justify-end gap-2"><x-button variant="ghost" :href="route('accounting.customers.ledger', [$customer, 'from' => '1900-01-01', 'to' => now()->toDateString()])">View ledger</x-button>@can('invoices.create')<x-button variant="ghost" :href="route('invoices.create', ['customer' => $customer->ulid])">Make bill</x-button>@endcan</div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="p-6 text-center text-sm text-slate-500">No customers yet.</p>
        @endif
    </x-card>
</x-layouts.app>
