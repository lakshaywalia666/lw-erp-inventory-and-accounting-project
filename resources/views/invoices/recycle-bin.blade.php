<x-layouts.app title="Bill Recycle Bin" heading="Bill Recycle Bin" subheading="Deleted bills stay only here. Restore one to put it back into sales, stock and accounting.">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form class="flex max-w-xl flex-1 gap-2">
            <x-input name="search" :value="request('search')" placeholder="Bill, customer, phone or reason…"/>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>
        <div class="flex flex-wrap gap-2">
            @can('payments.cancel')<x-button variant="secondary" :href="route('payments.recycle-bin')">Payment Recycle Bin</x-button>@endcan
            <x-button variant="secondary" :href="route('invoices.index')">Back to sales</x-button>
        </div>
    </div>

    @if($invoices->count())
        <div x-data="recycleBinActions">
            <div class="mb-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Bulk actions</p>
                        <p class="text-xs text-slate-500">Select bills below, or use an all-items action. Permanent deletion cannot be undone.</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <x-input name="password" type="password" label="Current password for permanent delete" autocomplete="current-password" form="invoice-recycle-form"/>
                        <form id="invoice-recycle-form" method="POST" action="{{ route('invoices.recycle-bin.bulk') }}" @submit="prepare">
                            @csrf
                            <div class="flex flex-wrap gap-2">
                                <x-button type="submit" name="action" value="restore">Recover selected</x-button>
                                <x-button type="submit" name="action" value="restore" data-all="1" variant="secondary">Recover all bills</x-button>
                                <x-button type="submit" name="action" value="delete" variant="danger">Delete selected permanently</x-button>
                                <x-button type="submit" name="action" value="delete" data-all="1" variant="danger">Delete all bills permanently</x-button>
                            </div>
                        </form>
                    </div>
                </div>
                @error('ids')<p class="mt-2 field-error">{{ $message }}</p>@enderror
                @error('invoices')<p class="mt-2 field-error">{{ $message }}</p>@enderror
                @error('password')<p class="mt-2 field-error">{{ $message }}</p>@enderror
            </div>
            <div class="table-shell">
                <table class="data-table">
                    <thead><tr><th><input type="checkbox" aria-label="Select all bills" @change="toggleAll" class="h-4 w-4 rounded border-slate-300"></th><th>Bill</th><th>Customer</th><th>Bill date</th><th>Deleted</th><th>Reason</th><th class="text-right">Total</th><th class="text-right">Action</th></tr></thead>
                    <tbody>
                        @foreach($invoices as $invoice)
                            <tr>
                                <td><input type="checkbox" aria-label="Select {{ $invoice->invoice_number ?: 'draft bill' }}" data-recycle-id="{{ $invoice->ulid }}" class="h-4 w-4 rounded border-slate-300"></td>
                                <td class="font-semibold">{{ $invoice->invoice_number ?: 'Draft bill' }}<div class="text-xs font-normal text-slate-500">Deleted bill</div></td>
                                <td>{{ $invoice->customer?->name ?? $invoice->customer_name }}</td>
                                <td class="whitespace-nowrap">{{ $invoice->invoice_date->format($business['date_format']) }}</td>
                                <td class="whitespace-nowrap">{{ $invoice->cancelled_at?->format($business['date_format'].' H:i') ?? '—' }}@if($invoice->cancelledBy)<div class="text-xs text-slate-500">by {{ $invoice->cancelledBy->name }}</div>@endif</td>
                                <td class="max-w-sm whitespace-normal">{{ $invoice->cancellation_reason ?: '—' }}</td>
                                <td class="whitespace-nowrap text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->grand_total, 2) }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('invoices.restore', $invoice) }}">
                                        @csrf
                                        <x-button type="submit">Restore bill</x-button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-5">{{ $invoices->links() }}</div>
        </div>
    @else
        <x-empty-state title="Bill Recycle Bin is empty" message="Deleted bills will appear here so they can be restored."/>
    @endif
</x-layouts.app>
