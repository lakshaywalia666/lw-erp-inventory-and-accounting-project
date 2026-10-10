<x-layouts.app title="Money received" heading="Money received" subheading="Simple customer receipts. Deleted receipts are not shown.">
<div x-data="transactionDelete"
     data-delete-url="{{ old('_delete_url') }}"
     data-delete-label="{{ old('_delete_label') }}"
     data-delete-kind="{{ old('_delete_kind') }}"
     data-delete-open="{{ $errors->has('reason') || $errors->has('password') ? '1' : '0' }}">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form class="flex max-w-xl flex-1 gap-2"><x-input name="search" :value="request('search')" placeholder="Receipt, reference or customer…"/><x-button type="submit" variant="secondary">Search</x-button></form>
        <div class="flex flex-wrap gap-2">
            @can('invoices.cancel')<x-button variant="secondary" :href="route('invoices.recycle-bin')">Bill Recycle Bin</x-button>@endcan
            @can('payments.cancel')<x-button variant="secondary" :href="route('payments.recycle-bin')">Recycle Bin</x-button>@endcan
            @can('payments.create')<x-button :href="route('payments.create')">+ Receive money</x-button>@endcan
        </div>
    </div>
    @if($payments->count())
        <div class="table-shell">
            <table class="data-table">
                <thead><tr><th>Receipt</th><th>Customer</th><th>Date</th><th>Method</th><th class="text-right">Amount</th><th class="sticky right-0 z-20 bg-slate-50 text-right dark:bg-slate-900/95">Actions</th></tr></thead>
                <tbody>
                    @foreach($payments as $payment)
                        <tr>
                            <td><a class="font-semibold hover:underline" href="{{ route('payments.show', $payment) }}">{{ $payment->receipt_number }}</a>@if($payment->reference)<div class="text-xs text-slate-500">{{ $payment->reference }}</div>@endif</td>
                            <td><a class="hover:underline" href="{{ route('customers.show', $payment->customer) }}">{{ $payment->customer?->name ?? '—' }}</a></td>
                            <td>{{ $payment->payment_date->format($business['date_format']) }}</td>
                            <td>{{ $payment->method->name }}</td>
                            <td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $payment->amount, 2) }}</td>
                            <td class="sticky right-0 z-10 bg-white dark:bg-slate-900">
                                <x-transaction-actions
                                    :open-url="route('payments.show', $payment)"
                                    open-label="View receipt"
                                    :delete-url="auth()->user()->can('payments.cancel') ? route('payments.cancel', $payment) : null"
                                    :delete-kind="auth()->user()->can('payments.cancel') ? 'payment' : null"
                                    :delete-label="$payment->receipt_number.' · '.($payment->customer?->name ?? 'Customer')"
                                />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $payments->links() }}</div>
    @else
        <x-empty-state title="No money received" message="Receive money from a customer or change the search." action="Receive money" :href="auth()->user()->can('payments.create') ? route('payments.create') : null"/>
    @endif
    @can('payments.cancel')<x-transaction-delete-dialog/>@endcan
</div>
</x-layouts.app>
