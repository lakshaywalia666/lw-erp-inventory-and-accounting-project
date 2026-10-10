<x-layouts.app title="Receive money" heading="Receive money" subheading="Choose the customer and enter the amount. A receipt updates their balance and never creates a new bill.">
    <x-card title="1. Choose customer" class="mb-6">
        <form method="GET" action="{{ route('payments.create') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1"><x-select name="customer" label="Customer" required><option value="">Choose a customer</option>@foreach($customers as $customer)<option value="{{ $customer->ulid }}" @selected($selectedCustomer?->is($customer))>{{ $customer->customer_code }} · {{ $customer->name }} · {{ $customer->primary_phone }}</option>@endforeach</x-select></div>
            <x-button type="submit" variant="secondary">Continue</x-button>
        </form>
    </x-card>

    @if($selectedCustomer)
        @php($requestedInvoice = request('invoice'))
        @php($requestedBalance = $requestedInvoice ? (float) ($openInvoices->firstWhere('ulid', $requestedInvoice)?->balance_due ?? 0) : 0)
        @php($currentOutstanding = max(0, (float) $customerBalance))
        @php($currentAdvance = max(0, -(float) $customerBalance))
        <form method="POST" action="{{ route('payments.store') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">
            <x-card :title="'2. Money received from '.$selectedCustomer->name" subtitle="Just enter the receipt; the oldest unpaid bills update automatically.">
                <div class="mb-5 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950"><p class="text-sm text-slate-500">Current outstanding</p><p class="mt-1 text-2xl font-semibold text-amber-700 dark:text-amber-300">{{ $business['currency_symbol'] }}{{ number_format($currentOutstanding, 2) }}</p></div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950"><p class="text-sm text-slate-500">Current advance payment</p><p class="mt-1 text-2xl font-semibold text-emerald-700 dark:text-emerald-300">{{ $business['currency_symbol'] }}{{ number_format($currentAdvance, 2) }}</p></div>
                </div>
                <p class="mb-5 text-sm text-slate-500">This receipt reduces the customer’s total outstanding. Any extra amount automatically appears as advance payment.</p>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <x-input name="payment_date" label="Payment date" type="date" :value="old('payment_date', now()->format('Y-m-d'))" required/>
                    <x-input name="amount" label="Amount received" type="number" min="0.01" step="0.01" :value="old('amount', $requestedBalance ?: '')" required autofocus/>
                    <x-select name="payment_method_id" label="Payment method" required><option value="">Choose method</option>@foreach($methods as $method)<option value="{{ $method->id }}" @selected((string) old('payment_method_id') === (string) $method->id)>{{ $method->name }}{{ $method->requires_reference ? ' · reference required' : '' }}</option>@endforeach</x-select>
                    <x-select name="bank_account_id" label="Money received in" required><option value="">Choose account</option>@foreach($bankAccounts as $account)<option value="{{ $account->id }}" @selected((string) old('bank_account_id', $bankAccounts->firstWhere('is_default', true)?->id) === (string) $account->id)>{{ $account->name }}{{ $account->bank_name ? ' · '.$account->bank_name : '' }}</option>@endforeach</x-select>
                    <x-input name="reference" label="Reference (optional)" :value="old('reference')"/>
                    <div class="md:col-span-2 xl:col-span-1"><x-textarea name="notes" label="Notes (optional)" rows="2">{{ old('notes') }}</x-textarea></div>
                </div>
            </x-card>
            <div class="flex justify-end gap-3"><x-button variant="secondary" :href="route('payments.index')">Cancel</x-button><x-button type="submit">Save money received</x-button></div>
        </form>
    @endif
</x-layouts.app>
