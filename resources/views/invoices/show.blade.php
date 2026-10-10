@php
    $tone = match($invoice->status) {'paid' => 'green', 'confirmed', 'partially_paid' => 'blue', 'overdue', 'partially_returned' => 'amber', 'cancelled', 'returned' => 'red', default => 'slate'};
    $returnable = in_array($invoice->status, ['confirmed', 'partially_paid', 'paid', 'overdue', 'partially_returned'], true);
@endphp
<x-layouts.app :title="$invoice->invoice_number ?: 'Draft invoice'" :heading="$invoice->invoice_number ?: 'Draft invoice'" :subheading="$invoice->customer_name.' · '.$invoice->invoice_date->format($business['date_format'])">
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <x-badge :tone="$tone">{{ str($invoice->status)->replace('_', ' ')->headline() }}</x-badge>
        @if($invoice->status === 'draft')
            @can('invoices.edit')<x-button :href="route('invoices.edit', $invoice)">Edit draft</x-button>@endcan
            @can('invoices.confirm')<form method="POST" action="{{ route('invoices.confirm', $invoice) }}">@csrf<x-button type="submit">Confirm & post</x-button></form>@endcan
        @else
            <x-button variant="secondary" target="_blank" rel="noopener" :href="route('invoices.pdf', $invoice)">View PDF</x-button>
            <x-button variant="secondary" :href="route('invoices.pdf', [$invoice, 'download' => 1])">Download PDF</x-button>
            @if($shareUrl)
                <div x-data="invoiceSharing" data-pdf-url="{{ $shareUrl }}" data-whatsapp-url="{{ $whatsappUrl }}" data-invoice-number="{{ $invoice->invoice_number }}" data-customer-name="{{ $invoice->customer_name }}">
                    <x-button type="button" variant="secondary" @click="open">Share / Send bill</x-button>
                    <div x-cloak x-show="visible" x-transition.opacity class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/60 p-4" @click.self="close" @keydown.escape.window="close">
                        <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-900" role="dialog" aria-modal="true" aria-label="Share invoice PDF">
                            <div class="flex items-start justify-between gap-4">
                                <div><h2 class="text-lg font-semibold">Send bill PDF</h2><p class="mt-1 text-sm text-slate-500">{{ $invoice->customer_name }} · {{ $invoice->invoice_number }}</p></div>
                                <button type="button" class="rounded-lg p-2 text-slate-500" @click="close" aria-label="Close share dialog">✕</button>
                            </div>
                            <p class="mt-5 text-sm leading-6 text-slate-600 dark:text-slate-300">Share the PDF file from your device, or open WhatsApp with the customer number and a secure bill link.</p>
                            <div class="mt-5 grid gap-3">
                                <x-button type="button" @click="sharePdf">Share PDF</x-button>
                                @if($whatsappUrl)
                                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">Open WhatsApp · {{ $whatsappNumber }}</a>
                                @else
                                    <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">Add a WhatsApp or primary phone number to this customer to enable direct WhatsApp sending.</p>
                                @endif
                                <a href="{{ $shareUrl }}" target="_blank" rel="noopener" class="text-center text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-300">Preview secure PDF link</a>
                            </div>
                            <p x-show="status" x-text="status" class="mt-4 text-center text-xs text-slate-500" aria-live="polite"></p>
                            <p class="mt-4 text-center text-xs text-slate-400">Secure link expires in 7 days.</p>
                        </section>
                    </div>
                </div>
            @endif
            @if((float) $invoice->balance_due > 0 && !in_array($invoice->status, ['cancelled', 'returned'], true))
                @can('payments.create')<x-button :href="route('payments.create', ['customer' => $invoice->customer->ulid, 'invoice' => $invoice->ulid])">Receive payment</x-button>@endcan
            @endif
        @endif
        <x-button variant="ghost" :href="route('customers.purchase-history', $invoice->customer)">Customer sales & bills</x-button>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Invoice details">
                <dl class="grid gap-5 sm:grid-cols-2">
                    <div><dt class="text-xs uppercase text-slate-500">Customer</dt><dd class="mt-1 font-semibold"><a class="hover:underline" href="{{ route('customers.show', $invoice->customer) }}">{{ $invoice->customer_name }}</a></dd><dd class="text-sm text-slate-500">{{ $invoice->customer_phone }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Invoice date</dt><dd class="mt-1">{{ $invoice->invoice_date->format($business['date_format']) }}</dd></div>
                    @if($invoice->due_date)<div><dt class="text-xs uppercase text-slate-500">Due date</dt><dd class="mt-1">{{ $invoice->due_date->format($business['date_format']) }}</dd></div>@endif
                    @if($invoice->reference)<div><dt class="text-xs uppercase text-slate-500">Reference</dt><dd class="mt-1">{{ $invoice->reference }}</dd></div>@endif
                    @if($invoice->supply_state)<div><dt class="text-xs uppercase text-slate-500">Place / state of supply</dt><dd class="mt-1">{{ $invoice->supply_state }}</dd></div>@endif
                    @if($invoice->billing_address)<div><dt class="text-xs uppercase text-slate-500">Billing address</dt><dd class="mt-1 whitespace-pre-line">{{ $invoice->billing_address }}</dd></div>@endif
                    @if($invoice->shipping_address)<div><dt class="text-xs uppercase text-slate-500">Shipping address</dt><dd class="mt-1 whitespace-pre-line">{{ $invoice->shipping_address }}</dd></div>@endif
                </dl>
            </x-card>

            <div class="table-shell">
                <table class="data-table">
                    <thead><tr><th>Item</th><th class="text-right">Qty</th><th class="text-right">Rate</th><th class="text-right">Tax</th><th class="text-right">Total</th></tr></thead>
                    <tbody>@foreach($invoice->items as $item)<tr><td><p class="font-semibold">{{ $item->description }}</p><p class="text-xs text-slate-500">{{ collect([$item->sku, $item->hsn_sac ? 'HSN/SAC '.$item->hsn_sac : null])->filter()->join(' · ') }}</p></td><td class="text-right">{{ rtrim(rtrim($item->quantity, '0'), '.') }} {{ $item->unit_name }}</td><td class="text-right">{{ $business['currency_symbol'] }}{{ number_format((float) $item->rate, 2) }}</td><td class="text-right">{{ rtrim(rtrim($item->tax_rate, '0'), '.') }}% · {{ $item->tax_inclusive ? 'included' : 'added' }}<div class="text-xs text-slate-500">{{ $business['currency_symbol'] }}{{ number_format((float) $item->tax_amount, 2) }}</div></td><td class="text-right font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $item->line_total, 2) }}</td></tr>@endforeach</tbody>
                </table>
            </div>

            @if($allocations->isNotEmpty())
                <x-card title="Money received"><div class="divide-y divide-slate-100 dark:divide-slate-800">@foreach($allocations as $allocation)<div class="flex items-center justify-between gap-4 py-3 text-sm"><div><a class="font-semibold hover:underline" href="{{ route('payments.show', $allocation->payment) }}">{{ $allocation->payment->receipt_number }}</a><p class="text-xs text-slate-500">{{ $allocation->payment->payment_date->format($business['date_format']) }}</p></div><span class="font-semibold">{{ $business['currency_symbol'] }}{{ number_format((float) $allocation->amount, 2) }}</span></div>@endforeach</div></x-card>
            @endif

            @if($returnable && auth()->user()->can('invoices.return'))
                <x-card title="Create sales return" subtitle="Only quantities not already returned are available. This restores stock and posts a credit note.">
                    <form method="POST" action="{{ route('invoices.return', $invoice) }}" class="space-y-4">@csrf
                        <div class="grid gap-4 sm:grid-cols-2"><x-input name="return_date" label="Return date" type="date" :value="now()->format('Y-m-d')" required/><x-textarea name="reason" label="Reason" rows="2" required/></div>
                        <div class="table-shell"><table class="data-table"><thead><tr><th>Item</th><th>Sold</th><th>Already returned</th><th>Return now</th></tr></thead><tbody>@foreach($invoice->items as $index => $item)@php($returnedQty = (float) ($returned[$item->id] ?? 0))@php($remaining = max(0, (float) $item->quantity - $returnedQty))<tr><td>{{ $item->description }}<input type="hidden" name="items[{{ $index }}][invoice_item_id]" value="{{ $item->id }}"></td><td>{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td><td>{{ rtrim(rtrim(number_format($returnedQty, 4, '.', ''), '0'), '.') }}</td><td><input class="field w-32" type="number" name="items[{{ $index }}][quantity]" min="0" max="{{ $remaining }}" step="0.0001" value="0" @disabled($remaining <= 0)></td></tr>@endforeach</tbody></table></div>
                        <x-button type="submit" variant="secondary">Post sales return</x-button>
                    </form>
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Amount summary">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->subtotal, 2) }}</dd></div>
                    @if((float) $invoice->item_discount)<div class="flex justify-between"><dt class="text-slate-500">Item discounts</dt><dd>− {{ $business['currency_symbol'] }}{{ number_format((float) $invoice->item_discount, 2) }}</dd></div>@endif
                    @if((float) $invoice->invoice_discount)<div class="flex justify-between"><dt class="text-slate-500">Invoice discount</dt><dd>− {{ $business['currency_symbol'] }}{{ number_format((float) $invoice->invoice_discount, 2) }}</dd></div>@endif
                    <div class="flex justify-between"><dt class="text-slate-500">Taxable amount</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->taxable_amount, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Tax</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->tax_total, 2) }}</dd></div>
                    @if((float) $invoice->shipping_charge)<div class="flex justify-between"><dt class="text-slate-500">Shipping</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->shipping_charge, 2) }}</dd></div>@endif
                    @foreach($invoice->charges as $charge)<div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $charge->label }}</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $charge->amount, 2) }}</dd></div>@endforeach
                    @if($invoice->charges->isEmpty() && (float) $invoice->additional_charge)<div class="flex justify-between"><dt class="text-slate-500">Other charge</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->additional_charge, 2) }}</dd></div>@endif
                    @if((float)$invoice->round_off)<div class="flex justify-between"><dt class="text-slate-500">Round off</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->round_off, 2) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-3 text-lg font-bold dark:border-slate-800"><dt>Grand total</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->grand_total, 2) }}</dd></div>
                    <div class="flex justify-between text-emerald-600"><dt>Paid</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->amount_paid, 2) }}</dd></div>
                    <div class="flex justify-between text-lg font-bold text-amber-600"><dt>Balance due</dt><dd>{{ $business['currency_symbol'] }}{{ number_format((float) $invoice->balance_due, 2) }}</dd></div>
                </dl>
                <p class="mt-4 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500 dark:border-slate-800">{{ $amountInWords }}</p>
            </x-card>

            @if($invoice->notes)<x-card title="Bill note"><p class="whitespace-pre-line text-sm">{{ $invoice->notes }}</p></x-card>@endif
            @if($invoice->terms)<x-card title="Terms and conditions"><p class="whitespace-pre-line text-sm">{{ $invoice->terms }}</p></x-card>@endif

            @if(in_array($invoice->status, ['draft', 'confirmed', 'overdue', 'partially_paid', 'paid'], true) && auth()->user()->can('invoices.cancel'))
                <x-card id="delete-bill" title="Delete bill" subtitle="This removes the bill from visible sales and the ledger, restores its stock, and keeps any money already received as customer advance.">
                    <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" class="space-y-4" onsubmit="return confirm('Delete this bill from the customer sales and balance?')">@csrf<x-textarea name="reason" label="Reason" rows="3" required/><x-input name="password" label="Your password" type="password" required/><x-button type="submit" variant="danger">Delete bill</x-button></form>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
