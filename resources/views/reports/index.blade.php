<x-layouts.app title="Reports" heading="Report center" subheading="Live operational and accounting reports with CSV, Excel and PDF exports.">
    @php($groups=['Sales & customers'=>['sales-register','customer-item-sales'],'Purchases'=>['purchase-register'],'Inventory'=>['inventory-valuation'],'Accounting'=>['day-book','trial-balance','profit-loss','balance-sheet','cash-bank'],'Outstanding'=>['receivables','payables']])
    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">@foreach($groups as $group=>$keys)<x-card :title="$group"><div class="space-y-2">@foreach($keys as $key)<a href="{{ route('reports.show',$key) }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold transition hover:border-indigo-300 hover:bg-indigo-50 dark:border-slate-800 dark:hover:bg-slate-800"><span>{{ $reports[$key] }}</span><span>→</span></a>@endforeach</div></x-card>@endforeach</div>
    @can('reports.export')
        <x-card class="mt-6" title="Complete business Excel" subtitle="Customers, suppliers, products, stock, item-level sales and purchases, payments and ledgers. Leave dates blank for all time.">
            <form method="GET" action="{{ route('business.complete-export') }}" class="grid gap-3 sm:grid-cols-3">
                <x-input name="from" label="From date" type="date"/>
                <x-input name="to" label="To date" type="date"/>
                <div class="flex items-end"><x-button type="submit">Download Excel</x-button></div>
            </form>
        </x-card>
    @endcan
</x-layouts.app>
