<x-layouts.app :title="$payment->receipt_number" :heading="$payment->receipt_number" :subheading="($payment->customer?->name ?? $payment->supplier?->name).' · '.$payment->payment_date->format($business['date_format'])">
    <div class="mb-6 flex flex-wrap gap-3"><x-badge :tone="$payment->status === 'confirmed' ? 'green' : 'red'">{{ $payment->status === 'confirmed' ? 'Received' : 'Deleted' }}</x-badge><x-button variant="secondary" target="_blank" rel="noopener" :href="route('payments.pdf', $payment)">View receipt</x-button><x-button variant="secondary" :href="route('payments.pdf', [$payment, 'download' => 1])">Download receipt</x-button>@if($payment->customer)<x-button variant="ghost" :href="route('customers.show', $payment->customer)">Customer ledger</x-button>@endif</div>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Receipt details" subtitle="The customer balance and oldest unpaid bills were updated automatically.">
                <dl class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs uppercase text-slate-500">Customer</dt><dd class="mt-1 font-semibold">@if($payment->customer)<a class="hover:underline" href="{{ route('customers.show', $payment->customer) }}">{{ $payment->customer->name }}</a>@else{{ $payment->supplier?->name }}@endif</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Date</dt><dd class="mt-1">{{ $payment->payment_date->format($business['date_format']) }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Method</dt><dd class="mt-1">{{ $payment->method->name }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Money received in</dt><dd class="mt-1">{{ $payment->bankAccount->name }}</dd></div>
                    <div><dt class="text-xs uppercase text-slate-500">Reference</dt><dd class="mt-1">{{ $payment->reference ?: '—' }}</dd></div>
                </dl>
                @if($payment->notes)<p class="mt-5 whitespace-pre-line border-t border-slate-100 pt-5 text-sm dark:border-slate-800">{{ $payment->notes }}</p>@endif
            </x-card>
        </div>
        <div class="space-y-6">
            <x-card title="Amount received"><p class="text-3xl font-bold">{{ $business['currency_symbol'] }}{{ number_format((float) $payment->amount, 2) }}</p><p class="mt-3 text-sm leading-6 text-slate-500">{{ $amountInWords }}</p></x-card>
            @if($payment->status === 'confirmed' && auth()->user()->can('payments.cancel'))
                <x-card id="delete-payment" title="Delete receipt" subtitle="This removes the payment from every normal screen and restores the bill balance. You can recover it from the Recycle Bin.">
                    <form method="POST" action="{{ route('payments.cancel', $payment) }}" class="space-y-4" onsubmit="return confirm('Move this receipt to the Recycle Bin?')">@csrf<x-textarea name="reason" label="Reason" rows="3" required/><x-input name="password" label="Your password" type="password" required/><x-button type="submit" variant="danger">Move to Recycle Bin</x-button></form>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
