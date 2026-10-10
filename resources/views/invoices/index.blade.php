<x-layouts.app title="Sales invoices" heading="Sales invoices" subheading="Each row is one sale bill. Receiving money never creates another invoice.">
<div x-data="transactionDelete"
     data-delete-url="{{ old('_delete_url') }}"
     data-delete-label="{{ old('_delete_label') }}"
     data-delete-kind="{{ old('_delete_kind') }}"
     data-delete-open="{{ $errors->has('reason') || $errors->has('password') ? '1' : '0' }}">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form class="flex max-w-2xl flex-1 flex-col gap-2 sm:flex-row">
            <x-input name="search" :value="$search" placeholder="Invoice, customer or phone…"/>
            <x-select name="status" class="sm:max-w-48">
                <option value="">All statuses</option>
                @foreach(['draft','confirmed','partially_paid','paid','overdue','partially_returned','returned'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ str($status)->replace('_', ' ')->headline() }}</option>
                @endforeach
            </x-select>
            <x-button type="submit" variant="secondary">Filter</x-button>
        </form>
        <div class="flex flex-wrap gap-2">
            @can('invoices.cancel')<x-button variant="secondary" :href="route('invoices.recycle-bin')">Bill Recycle Bin</x-button>@endcan
            @can('invoices.create')<x-button :href="route('invoices.create')">+ Make bill</x-button>@endcan
        </div>
    </div>

    @if($invoices->count())
        <div class="table-shell">
            <table class="data-table">
                <thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Total</th><th>Balance</th><th>Status</th><th class="sticky right-0 z-20 bg-slate-50 text-right dark:bg-slate-900/95">Actions</th></tr></thead>
                <tbody>
                @foreach($invoices as $invoice)
                    @php($tone = match($invoice->status) {'paid' => 'green', 'confirmed', 'partially_paid' => 'blue', 'overdue', 'partially_returned' => 'amber', 'cancelled', 'returned' => 'red', default => 'slate'})
                    @php($canDeleteBill = in_array($invoice->status, ['draft', 'confirmed', 'overdue', 'partially_paid', 'paid'], true))
                    @php($deleteHint = 'Bills with sales returns cannot be deleted.')
                    <tr>
                        <td><a class="font-semibold text-slate-950 hover:underline dark:text-white" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number ?: 'Draft · '.str($invoice->ulid)->substr(-6) }}</a></td>
                        <td><a class="hover:underline" href="{{ route('customers.show', $invoice->customer) }}">{{ $invoice->customer_name }}</a><div class="text-xs text-slate-500">{{ $invoice->customer_phone }}</div></td>
                        <td>{{ $invoice->invoice_date->format($business['date_format']) }}</td>
                        <td>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->grand_total, 2) }}</td>
                        <td class="font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->balance_due, 2) }}</td>
                        <td><x-badge :tone="$tone">{{ str($invoice->status)->replace('_', ' ')->headline() }}</x-badge></td>
                        <td class="sticky right-0 z-10 bg-white dark:bg-slate-900">
                            <x-transaction-actions
                                :open-url="route('invoices.show', $invoice)"
                                :delete-url="auth()->user()->can('invoices.cancel') && $canDeleteBill ? route('invoices.cancel', $invoice) : null"
                                :delete-kind="auth()->user()->can('invoices.cancel') ? 'bill' : null"
                                :delete-label="($invoice->invoice_number ?: 'Draft bill').' · '.$invoice->customer_name"
                                :delete-hint="$deleteHint"
                            />
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $invoices->links() }}</div>
    @else
        <x-empty-state title="No invoices found" message="Create the first sale or change the current filters." action="Make bill" :href="auth()->user()->can('invoices.create') ? route('invoices.create') : null"/>
    @endif
    @can('invoices.cancel')<x-transaction-delete-dialog/>@endcan
</div>
</x-layouts.app>
