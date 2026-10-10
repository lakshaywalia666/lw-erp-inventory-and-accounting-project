<x-layouts.app title="Payment Recycle Bin" heading="Payment Recycle Bin" subheading="Deleted payments stay only here. Restore one to put it back into the customer ledger, bills and accounting.">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form class="flex max-w-xl flex-1 gap-2">
            <x-input name="search" :value="request('search')" placeholder="Receipt, customer, reference or reason…"/>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>
        <div class="flex flex-wrap gap-2">
            @can('invoices.cancel')<x-button variant="secondary" :href="route('invoices.recycle-bin')">Bill Recycle Bin</x-button>@endcan
            <x-button variant="secondary" :href="route('payments.index')">Back to money received</x-button>
        </div>
    </div>

    @if($payments->count())
        <div x-data="recycleBinActions">
            <div class="mb-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Bulk actions</p>
                        <p class="text-xs text-slate-500">Select payments below, or use an all-items action. Permanent deletion cannot be undone.</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <x-input name="password" type="password" label="Current password for permanent delete" autocomplete="current-password" form="payment-recycle-form"/>
                        <form id="payment-recycle-form" method="POST" action="{{ route('payments.recycle-bin.bulk') }}" @submit="prepare">
                            @csrf
                            <div class="flex flex-wrap gap-2">
                                <x-button type="submit" name="action" value="restore">Recover selected</x-button>
                                <x-button type="submit" name="action" value="restore" data-all="1" variant="secondary">Recover all payments</x-button>
                                <x-button type="submit" name="action" value="delete" variant="danger">Delete selected permanently</x-button>
                                <x-button type="submit" name="action" value="delete" data-all="1" variant="danger">Delete all payments permanently</x-button>
                            </div>
                        </form>
                    </div>
                </div>
                @error('ids')<p class="mt-2 field-error">{{ $message }}</p>@enderror
                @error('payments')<p class="mt-2 field-error">{{ $message }}</p>@enderror
                @error('password')<p class="mt-2 field-error">{{ $message }}</p>@enderror
            </div>
            <div class="table-shell">
                <table class="data-table">
                    <thead><tr><th><input type="checkbox" aria-label="Select all payments" @change="toggleAll" class="h-4 w-4 rounded border-slate-300"></th><th>Receipt</th><th>Customer</th><th>Payment date</th><th>Deleted</th><th>Reason</th><th class="text-right">Amount</th><th></th></tr></thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td><input type="checkbox" aria-label="Select {{ $payment->receipt_number }}" data-recycle-id="{{ $payment->ulid }}" class="h-4 w-4 rounded border-slate-300"></td>
                                <td class="font-semibold">{{ $payment->receipt_number }}@if($payment->reference)<div class="text-xs font-normal text-slate-500">{{ $payment->reference }}</div>@endif</td>
                                <td>{{ $payment->customer?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $payment->payment_date->format($business['date_format']) }}</td>
                                <td class="whitespace-nowrap">{{ $payment->cancelled_at?->format($business['date_format'].' H:i') ?? '—' }}@if($payment->cancelledBy)<div class="text-xs text-slate-500">by {{ $payment->cancelledBy->name }}</div>@endif</td>
                                <td class="max-w-sm whitespace-normal">{{ $payment->cancellation_reason ?: '—' }}</td>
                                <td class="whitespace-nowrap text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $payment->amount, 2) }}</td>
                                <td>
                                    <form method="POST" action="{{ route('payments.restore', $payment) }}">
                                        @csrf
                                        <x-button type="submit">Restore</x-button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-5">{{ $payments->links() }}</div>
        </div>
    @else
        <x-empty-state title="Recycle Bin is empty" message="Deleted customer payments will appear here so they can be restored."/>
    @endif
</x-layouts.app>
