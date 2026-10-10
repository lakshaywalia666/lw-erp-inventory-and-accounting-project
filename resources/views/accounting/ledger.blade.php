@php($isCustomer = $party instanceof \App\Models\Customer)
@php($openingOutstanding = max(0, (float) $opening))
@php($openingAdvance = max(0, -(float) $opening))
<x-layouts.app :title="$party->name.' ledger'" :heading="$party->name.' ledger'" :subheading="$isCustomer ? $party->customer_code.' · Bills increase the balance; money received and returns reduce it.' : $party->supplier_code.' · Supplier statement'">
<div x-data="transactionDelete"
     data-delete-url="{{ old('_delete_url') }}"
     data-delete-label="{{ old('_delete_label') }}"
     data-delete-kind="{{ old('_delete_kind') }}"
     data-delete-open="{{ $errors->has('reason') || $errors->has('password') ? '1' : '0' }}">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <form class="flex flex-col gap-3 sm:flex-row">
            <x-input name="from" label="From" type="date" :value="$from"/>
            <x-input name="to" label="To" type="date" :value="$to"/>
            <div class="flex items-end gap-2"><x-button type="submit" variant="secondary">Apply</x-button><x-button variant="ghost" :href="$isCustomer ? route('accounting.customers.ledger', [$party, 'from' => '1900-01-01', 'to' => now()->toDateString()]) : route('accounting.suppliers.ledger', [$party, 'from' => '1900-01-01', 'to' => now()->toDateString()])">All time</x-button></div>
        </form>
        <div class="flex flex-wrap gap-2">
            @if($isCustomer)
                <x-button variant="secondary" :href="route('accounting.customers.ledger.download', [$party, 'from' => $from, 'to' => $to, 'format' => 'pdf'])">Download PDF</x-button>
                <x-button variant="secondary" :href="route('accounting.customers.ledger.download', [$party, 'from' => $from, 'to' => $to, 'format' => 'xlsx'])">Download Excel</x-button>
            @endif
            <x-button variant="secondary" :href="$isCustomer ? route('customers.show', $party) : route('suppliers.show', $party)">{{ $isCustomer ? 'Back to customer' : 'Back to supplier' }}</x-button>
        </div>
    </div>

    @if($isCustomer)
        <x-card title="Sales and payment ledger" subtitle="Each bill and receipt appears once. Extra money received is shown as advance payment.">
            <div class="table-shell">
                <table class="data-table" style="min-width: 1500px; table-layout: fixed;">
                    <colgroup>
                        <col style="width: 7%"><col style="width: 11%"><col style="width: 19%"><col style="width: 10%">
                        <col style="width: 10%"><col style="width: 10%"><col style="width: 10%"><col style="width: 10%"><col style="width: 13%">
                    </colgroup>
                    <thead><tr><th>Date</th><th>SKU / Type</th><th>Quantity × rate = amount</th><th>Bill / Receipt</th><th class="text-right">Bill amount (+)</th><th class="text-right">Payment / return (-)</th><th class="text-right">Outstanding</th><th class="text-right">Advance payment</th><th class="sticky right-0 z-20 bg-slate-50 text-right dark:bg-slate-900/95">Actions</th></tr></thead>
                    <tbody>
                        @if(abs((float) $opening) > 0.0001)
                            <tr><td>{{ \Carbon\CarbonImmutable::parse($from)->format($business['date_format']) }}</td><td class="font-semibold">OPENING</td><td>Balance brought forward</td><td>Opening</td><td></td><td></td><td class="text-right font-semibold text-amber-700 dark:text-amber-300">{{ $openingOutstanding > 0 ? $business['currency_symbol'].number_format($openingOutstanding, 2) : '—' }}</td><td class="text-right font-semibold text-emerald-700 dark:text-emerald-300">{{ $openingAdvance > 0 ? $business['currency_symbol'].number_format($openingAdvance, 2) : '—' }}</td><td></td></tr>
                        @endif
                        @foreach($rows as $row)
                            <tr>
                                <td class="whitespace-nowrap" style="vertical-align: top;">{{ $row['date']->format($business['date_format']) }}</td>
                                <td class="whitespace-normal font-semibold leading-5" style="vertical-align: top;">
                                    @if($row['products'] !== [])
                                        <div class="space-y-1">@foreach(collect($row['products'])->pluck('sku')->unique() as $sku)<div style="overflow-wrap: anywhere;">{{ $sku }}</div>@endforeach</div>
                                    @else
                                        <span style="overflow-wrap: anywhere;">{{ $row['sku'] }}</span>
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
                                        <span class="leading-5" style="overflow-wrap: anywhere;">{{ $row['particulars'] }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-normal leading-5" style="vertical-align: top;">@if($row['url'])<a class="font-semibold hover:underline" style="overflow-wrap: anywhere;" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>@else{{ $row['reference'] }}@endif</td>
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
                                        :delete-label="$row['reference'].' · '.$party->name"
                                        :delete-hint="$row['delete_hint']"
                                    />
                                </td>
                            </tr>
                        @endforeach
                        @if($rows->isEmpty() && abs((float) $opening) < 0.0001)<tr><td colspan="9" class="p-8 text-center text-sm text-slate-500">No bills, money received, or returns in this period.</td></tr>@endif
                    </tbody>
                    <tfoot><tr class="font-bold"><td colspan="6" class="p-4 text-right">Current customer balance</td><td class="p-4 text-right text-amber-700 dark:text-amber-300">{{ $balance > 0 ? $business['currency_symbol'].number_format($balance, 2) : '—' }}</td><td class="p-4 text-right text-emerald-700 dark:text-emerald-300">{{ $balance < 0 ? $business['currency_symbol'].number_format(abs($balance), 2) : '—' }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </x-card>
    @else
        <x-card>
            <div class="table-shell"><table class="data-table"><thead><tr><th>Date</th><th>Entry</th><th>Particulars</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="text-right">Balance</th></tr></thead><tbody><tr><td>{{ $from }}</td><td>Opening</td><td>Balance brought forward</td><td></td><td></td><td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format(abs($opening), 2) }} {{ $opening >= 0 ? 'Dr' : 'Cr' }}</td></tr>@foreach($rows as $row)<tr><td>{{ $row['entry']->entry_date->format($business['date_format']) }}</td><td>{{ $row['entry']->entry_number }}</td><td>{{ $row['entry']->description }}</td><td class="text-right">{{ (float) $row['debit'] ? $business['currency_symbol'].number_format((float) $row['debit'], 2) : '—' }}</td><td class="text-right">{{ (float) $row['credit'] ? $business['currency_symbol'].number_format((float) $row['credit'], 2) : '—' }}</td><td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format(abs($row['balance']), 2) }} {{ $row['balance'] >= 0 ? 'Dr' : 'Cr' }}</td></tr>@endforeach</tbody></table></div>
        </x-card>
    @endif
    @if($isCustomer && (auth()->user()->can('invoices.cancel') || auth()->user()->can('payments.cancel')))
        <x-transaction-delete-dialog/>
    @endif
</div>
</x-layouts.app>
