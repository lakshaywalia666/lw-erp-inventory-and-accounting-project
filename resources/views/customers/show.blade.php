@php
    $outstanding = (float) $summary['outstanding'];
@endphp
<x-layouts.app :title="$customer->name" :heading="$customer->name" :subheading="$customer->customer_code.' · '.$customer->primary_phone">
<div x-data="transactionDelete"
     data-delete-url="{{ old('_delete_url') }}"
     data-delete-label="{{ old('_delete_label') }}"
     data-delete-kind="{{ old('_delete_kind') }}"
     data-delete-open="{{ $errors->has('reason') || $errors->has('password') ? '1' : '0' }}">
    <div class="mb-6 flex flex-wrap gap-3">
        @if(Route::has('invoices.create'))
            @can('invoices.create')<x-button :href="route('invoices.create', ['customer' => $customer->ulid])">+ Make bill</x-button>@endcan
        @endif
        @if(Route::has('payments.create'))
            @can('payments.create')<x-button variant="secondary" :href="route('payments.create', ['customer' => $customer->ulid])">Receive money</x-button>@endcan
        @endif
        <x-button variant="secondary" :href="route('customers.purchase-history', $customer)">Sales & old bills</x-button>
        @can('customers.edit')<x-button variant="secondary" :href="route('customers.edit', $customer)">Edit customer</x-button>@endcan
        @if(Route::has('accounting.customers.ledger'))
            @can('accounting.view')<x-button variant="secondary" :href="route('accounting.customers.ledger', $customer)">Accounting ledger</x-button>@endcan
        @endif
        @can('customers.export')<x-button variant="secondary" :href="route('customers.complete-export', $customer)">Complete Excel</x-button>@endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-card>
            <p class="text-sm text-slate-500">Total outstanding</p>
            <p class="mt-2 text-2xl font-semibold text-amber-700 dark:text-amber-300">{{ $business['currency_symbol'] }}{{ number_format($summary['amount_due'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">Amount still to receive from this customer.</p>
        </x-card>
        <x-card>
            <p class="text-sm text-slate-500">Advance payment</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-700 dark:text-emerald-300">{{ $business['currency_symbol'] }}{{ number_format($summary['advance_payment'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">Extra money already paid by this customer.</p>
        </x-card>
        <x-card><p class="text-sm text-slate-500">Total sales</p><p class="mt-2 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format($summary['net_sales'], 2) }}</p><p class="mt-1 text-xs text-slate-500">{{ $summary['total_invoices'] }} confirmed {{ str('bill')->plural($summary['total_invoices']) }}</p></x-card>
        <x-card><p class="text-sm text-slate-500">Amount received</p><p class="mt-2 text-2xl font-semibold">{{ $business['currency_symbol'] }}{{ number_format($summary['received'], 2) }}</p></x-card>
    </div>

    <div class="mt-6">
        <x-card title="Customer statement" subtitle="Each bill and receipt appears once. Bills add to outstanding; payments and returns reduce it; extra money becomes advance payment.">
            <div class="table-shell">
                <table class="data-table" style="min-width: 1500px; table-layout: fixed;">
                    <colgroup>
                        <col style="width: 7%"><col style="width: 11%"><col style="width: 10%"><col style="width: 19%">
                        <col style="width: 10%"><col style="width: 10%"><col style="width: 10%"><col style="width: 10%"><col style="width: 13%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>SKU / Type</th>
                            <th>Transaction</th>
                            <th>Quantity × rate = amount</th>
                            <th class="text-right">Bill amount (+)</th>
                            <th class="text-right">Payment / return (-)</th>
                            <th class="text-right">Outstanding</th>
                            <th class="text-right">Advance payment</th>
                            <th class="sticky right-0 z-20 bg-slate-50 text-right dark:bg-slate-900/95">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if(abs((float) $statementOpening) > 0.0001)
                            <tr>
                                <td>Before first entry</td>
                                <td class="font-semibold">OPENING</td>
                                <td class="font-semibold">Configured opening balance</td>
                                <td>Balance brought forward</td>
                                <td class="text-right">{{ $statementOpening > 0 ? $business['currency_symbol'].number_format($statementOpening, 2) : '—' }}</td>
                                <td class="text-right">{{ $statementOpening < 0 ? $business['currency_symbol'].number_format(abs($statementOpening), 2) : '—' }}</td>
                                <td class="text-right font-semibold text-amber-700 dark:text-amber-300">{{ $statementOpening > 0 ? $business['currency_symbol'].number_format($statementOpening, 2) : '—' }}</td>
                                <td class="text-right font-semibold text-emerald-700 dark:text-emerald-300">{{ $statementOpening < 0 ? $business['currency_symbol'].number_format(abs($statementOpening), 2) : '—' }}</td>
                                <td></td>
                            </tr>
                        @endif
                        @foreach($statementRows as $row)
                            <tr>
                                <td class="whitespace-nowrap" style="vertical-align: top;">{{ $row['date']->format($business['date_format']) }}</td>
                                <td class="whitespace-normal font-semibold leading-5" style="vertical-align: top;">
                                    @if($row['products'] !== [])
                                        <div class="space-y-1">@foreach(collect($row['products'])->pluck('sku')->unique() as $sku)<div style="overflow-wrap: anywhere;">{{ $sku }}</div>@endforeach</div>
                                    @else
                                        <span style="overflow-wrap: anywhere;">{{ $row['sku'] }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-normal leading-5" style="vertical-align: top;">
                                    <p class="font-semibold">{{ $row['transaction'] }}</p>
                                    @if($row['url'])
                                        <a class="text-xs font-semibold text-sky-700 hover:underline dark:text-sky-300" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                                    @else
                                        <p class="text-xs text-slate-500">{{ $row['reference'] }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-normal" style="vertical-align: top;">
                                    @if($row['products'] !== [])
                                        <div class="space-y-1">
                                            @foreach($row['products'] as $product)
                                                <div class="leading-5 font-medium">{{ $product['quantity'] }} × {{ $business['currency_symbol'] }}{{ number_format($product['rate'], 2) }} = {{ $business['currency_symbol'] }}{{ number_format($product['amount'], 2) }}</div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="leading-5" style="overflow-wrap: anywhere;">{{ $row['particulars'] }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-right" style="vertical-align: top;">{{ $row['debit'] > 0 ? $business['currency_symbol'].number_format($row['debit'], 2) : '—' }}</td>
                                <td class="whitespace-nowrap text-right" style="vertical-align: top;">{{ $row['credit'] > 0 ? $business['currency_symbol'].number_format($row['credit'], 2) : '—' }}</td>
                                <td class="whitespace-nowrap text-right font-semibold text-amber-700 dark:text-amber-300" style="vertical-align: top;">{{ $row['outstanding'] > 0 ? $business['currency_symbol'].number_format($row['outstanding'], 2) : '—' }}</td>
                                <td class="whitespace-nowrap text-right font-semibold text-emerald-700 dark:text-emerald-300" style="vertical-align: top;">{{ $row['advance'] > 0 ? $business['currency_symbol'].number_format($row['advance'], 2) : '—' }}</td>
                                <td class="sticky right-0 z-10 bg-white dark:bg-slate-900" style="vertical-align: top;">
                                    @php($canDeleteRow = ($row['delete_kind'] === 'bill' && auth()->user()->can('invoices.cancel')) || ($row['delete_kind'] === 'payment' && auth()->user()->can('payments.cancel')))
                                    <x-transaction-actions
                                        :open-url="$row['url']"
                                        :delete-url="$canDeleteRow ? $row['delete_url'] : null"
                                        :delete-kind="$canDeleteRow ? $row['delete_kind'] : null"
                                        :delete-label="$row['reference'].' · '.$customer->name"
                                        :delete-hint="$row['delete_hint']"
                                    />
                                </td>
                            </tr>
                        @endforeach
                        @if($statementRows->isEmpty() && abs((float) $statementOpening) < 0.0001)
                            <tr><td colspan="9" class="p-8 text-center text-sm text-slate-500">No bills, payments, returns, or opening balance yet.</td></tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <td colspan="6" class="p-4 text-right">Current customer balance</td>
                            <td class="p-4 text-right text-amber-700 dark:text-amber-300">{{ $summary['amount_due'] > 0 ? $business['currency_symbol'].number_format($summary['amount_due'], 2) : '—' }}</td>
                            <td class="p-4 text-right text-emerald-700 dark:text-emerald-300">{{ $summary['advance_payment'] > 0 ? $business['currency_symbol'].number_format($summary['advance_payment'], 2) : '—' }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-card>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Contact and tax">
                <dl class="grid gap-5 sm:grid-cols-2">
                    <div><dt class="text-xs uppercase text-slate-500">Primary phone</dt><dd class="mt-1 font-medium"><a href="tel:{{ $customer->primary_phone }}">{{ $customer->primary_phone }}</a></dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Secondary phone</dt><dd class="mt-1">{{ $customer->secondary_phone ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Email</dt><dd class="mt-1">{{ $customer->email ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">GSTIN / tax ID</dt><dd class="mt-1">{{ $customer->tax_id ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Credit limit</dt><dd class="mt-1">{{ $customer->credit_limit ? $business['currency_symbol'].number_format((float) $customer->credit_limit, 2) : 'No limit set' }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Status</dt><dd class="mt-1"><x-badge :tone="$customer->status === 'active' ? 'green' : 'amber'">{{ str($customer->status)->replace('_', ' ')->headline() }}</x-badge></dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-2">@foreach($customer->tags as $tag)<x-badge>{{ $tag->name }}</x-badge>@endforeach</div>
            </x-card>

            <x-card title="Addresses">
                <div class="grid gap-6 sm:grid-cols-2">
                    @foreach(['billing' => 'Billing', 'shipping' => 'Shipping'] as $type => $label)
                        @php($address = $customer->addresses->firstWhere('type', $type))
                        <div><h3 class="text-sm font-semibold">{{ $label }}</h3><p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600 dark:text-slate-300">{{ collect([$address?->line_1, $address?->line_2, $address?->city, $address?->state, $address?->postal_code, $address?->country])->filter()->join("\n") ?: 'Not provided' }}</p></div>
                    @endforeach
                </div>
            </x-card>

            <x-card title="Notes & activity">
                <form method="POST" action="{{ route('customers.notes.store', $customer) }}" class="space-y-3">@csrf<x-textarea name="note" label="Add an internal note" rows="3"/><x-button type="submit" variant="secondary">Add note</x-button></form>
                <div class="mt-5 divide-y divide-slate-100 dark:divide-slate-800">@foreach($customer->notesHistory as $note)<article class="py-4"><p class="whitespace-pre-line text-sm">{{ $note->note }}</p><p class="mt-2 text-xs text-slate-500">{{ $note->creator?->name ?? 'Unknown' }} · {{ $note->created_at->diffForHumans() }}</p></article>@endforeach @if($customer->notesHistory->isEmpty())<p class="py-5 text-sm text-slate-500">No timeline notes yet.</p>@endif</div>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Account summary">
                <dl class="space-y-3">@foreach(['Gross sales' => 'gross_sales', 'Tax' => 'taxes', 'Returns' => 'returns', 'Lifetime dealing' => 'lifetime_dealing'] as $label => $key)<div class="flex justify-between gap-3 text-sm"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-medium">{{ $business['currency_symbol'] }}{{ number_format($summary[$key], 2) }}</dd></div>@endforeach</dl>
            </x-card>

            @can('customers.merge')
                <x-card title="Merge duplicate" subtitle="All linked records move to the selected customer. This cannot be silently undone.">
                    <form method="POST" action="{{ route('customers.merge', $customer) }}" class="space-y-4" x-data="customerMergePicker(@js(route('customers.search')))" @submit="validateSelection($event)">
                        @csrf
                        <input type="hidden" name="target_customer" :value="selected ? selected.ulid : ''">
                        <div class="relative">
                            <label class="mb-1.5 block text-sm font-medium">Target customer</label>
                            <input class="field" x-model="query" @input.debounce.300ms="search" placeholder="Search code, name or phone">
                            <div x-cloak x-show="results.length" class="absolute z-20 mt-1 w-full rounded-xl border bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                <template x-for="result in results" :key="result.ulid"><button type="button" @click="choose(result)" class="block w-full rounded-lg p-2 text-left text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><span class="font-semibold" x-text="result.code + ' — ' + result.name"></span><span class="block text-xs text-slate-500" x-text="result.phone"></span></button></template>
                            </div>
                        </div>
                        <x-textarea name="reason" label="Merge reason" rows="3"/>
                        <x-input name="password" label="Confirm your password" type="password" required/>
                        <x-button type="submit" variant="danger">Merge into target</x-button>
                    </form>
                </x-card>
            @endcan
        </div>
    </div>
    @if(auth()->user()->can('invoices.cancel') || auth()->user()->can('payments.cancel'))
        <x-transaction-delete-dialog/>
    @endif
</div>
</x-layouts.app>
