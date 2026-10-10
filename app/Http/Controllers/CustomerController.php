<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\SalesReturn;
use App\Models\Tag;
use App\Services\Accounting\OpeningBalanceService;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerLedgerService;
use App\Services\Customers\CustomerMergeService;
use App\Services\Customers\DuplicateCustomerDetector;
use App\Services\Documents\NumberSequenceService;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request, PhoneNormalizer $phones, BusinessSettings $settings): View
    {
        $search = trim((string) $request->query('search'));
        $normalized = $phones->normalize($search, (string) $settings->get('default_country_code', '91'));
        $customers = Customer::query()->with('tags')->whereNull('merged_into_id')
            ->when($search, fn ($query) => $query->where(function ($query) use ($search, $normalized): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('tax_id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->when($normalized, fn ($query) => $query->orWhere('primary_phone_normalized', 'like', "%{$normalized}%")->orWhere('secondary_phone_normalized', 'like', "%{$normalized}%"));
            }))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()->paginate(25)->withQueryString();

        return view('customers.index', compact('customers', 'search'));
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer(['status' => 'active', 'opening_balance_type' => 'debit'])]);
    }

    public function store(
        StoreCustomerRequest $request,
        PhoneNormalizer $phones,
        BusinessSettings $settings,
        DuplicateCustomerDetector $duplicates,
        NumberSequenceService $sequences,
        AuditLogger $audit,
        OpeningBalanceService $openingBalances,
    ): RedirectResponse {
        $data = $request->validated();
        $this->enforceDuplicateReview($request, $duplicates->detect($data));
        $yearId = FinancialYear::query()->where('is_current', true)->value('id');

        $customer = DB::transaction(function () use ($data, $request, $phones, $settings, $sequences, $yearId, $openingBalances): Customer {
            $countryCode = (string) $settings->get('default_country_code', '91');
            $customer = Customer::query()->create([
                ...Arr::only($data, [
                    'name', 'primary_phone', 'secondary_phone', 'whatsapp_number', 'email',
                    'company_name', 'tax_id', 'category', 'opening_balance', 'opening_balance_type',
                    'credit_limit', 'notes', 'status',
                ]),
                'customer_code' => $sequences->next('customer', $yearId, 'CUS-', 6),
                'primary_phone_normalized' => $phones->normalize($data['primary_phone'], $countryCode),
                'secondary_phone_normalized' => $phones->normalize($data['secondary_phone'] ?? null, $countryCode),
                'whatsapp_normalized' => $phones->normalize($data['whatsapp_number'] ?? null, $countryCode),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->syncAddresses($customer, $data);
            $this->syncTags($customer, $data['tags'] ?? '');
            $openingBalances->customer($customer, $request->user()->id);

            return $customer;
        }, 5);
        $audit->log('customer.created', $customer, new: $customer->toArray());

        return redirect()->route('customers.show', $customer)->with('status', 'Customer created.');
    }

    public function show(Customer $customer, CustomerLedgerService $ledger): View|RedirectResponse
    {
        if ($customer->merged_into_id) {
            return redirect()->route('customers.show', $customer->mergedInto)->with('status', 'This customer was merged into the displayed profile.');
        }
        $customer->load(['addresses', 'tags', 'notesHistory.creator']);
        $opening = $ledger->configuredOpening($customer);
        $invoices = Invoice::query()->where('customer_id', $customer->id)->whereNotIn('status', ['draft', 'cancelled'])->get();
        $returns = (float) SalesReturn::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('grand_total');
        $received = (float) Payment::query()->where('customer_id', $customer->id)->where('type', 'received')->where('status', 'confirmed')->sum('amount');
        $ledgerBalance = $opening;
        $statementRows = $ledger->visibleLines($customer)
            ->map(function ($line) use ($ledger, &$ledgerBalance): array {
                return $ledger->present($line, $ledgerBalance);
            });
        $grossSales = (float) $invoices->sum('subtotal');
        $taxes = (float) $invoices->sum('tax_total');
        $netSales = (float) $invoices->sum('grand_total') - $returns;

        return view('customers.show', [
            'customer' => $customer,
            'summary' => [
                'total_invoices' => $invoices->count(),
                'gross_sales' => $grossSales,
                'taxes' => $taxes,
                'net_sales' => $netSales,
                'received' => $received,
                'returns' => $returns,
                'outstanding' => $ledgerBalance,
                'amount_due' => max(0.0, $ledgerBalance),
                'advance_payment' => max(0.0, -$ledgerBalance),
                'lifetime_dealing' => $netSales,
                'first_transaction' => $invoices->min('invoice_date'),
                'last_transaction' => $customer->last_transaction_at,
            ],
            'recentInvoices' => $invoices->sortByDesc('invoice_date')->take(10),
            'recentPayments' => Payment::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->latest('payment_date')->limit(10)->get(),
            'recentReturns' => SalesReturn::query()->where('customer_id', $customer->id)->with('invoice')->latest('return_date')->limit(10)->get(),
            'statementOpening' => $opening,
            'statementRows' => $statementRows,
        ]);
    }

    public function edit(Customer $customer): View
    {
        abort_if($customer->merged_into_id, 409, 'Merged customer records cannot be edited.');
        $customer->load(['addresses', 'tags']);

        return view('customers.form', compact('customer'));
    }

    public function purchaseHistory(Request $request, Customer $customer): View|RedirectResponse
    {
        if ($customer->merged_into_id) {
            return redirect()->route('customers.purchase-history', $customer->mergedInto)
                ->with('status', 'This customer was merged into the displayed profile.');
        }

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages(['from' => 'From date must not be after to date.']);
        }
        $search = trim((string) ($filters['search'] ?? ''));
        $historyQuery = InvoiceItem::query()
            ->with(['invoice', 'product'])
            ->withSum('returnItems as returned_quantity', 'quantity')
            ->whereHas('invoice', function ($query) use ($customer, $filters): void {
                $query->where('customer_id', $customer->id)
                    ->whereNotIn('status', ['draft', 'cancelled']);
                if (! empty($filters['from'])) {
                    $query->whereDate('invoice_date', '>=', $filters['from']);
                }
                if (! empty($filters['to'])) {
                    $query->whereDate('invoice_date', '<=', $filters['to']);
                }
            })
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%"));
            }))
            ->orderByDesc(Invoice::select('invoice_date')->whereColumn('invoices.id', 'invoice_items.invoice_id'))
            ->orderByDesc('invoice_items.id');

        $returnedItems = DB::table('sales_return_items')->select('invoice_item_id')
            ->selectRaw('SUM(quantity) as returned_quantity')->groupBy('invoice_item_id');
        $summaryQuery = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->leftJoin('products', 'products.id', '=', 'invoice_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoinSub($returnedItems, 'returned_items', fn ($join) => $join->on('returned_items.invoice_item_id', '=', 'invoice_items.id'))
            ->where('invoices.customer_id', $customer->id)->whereNotIn('invoices.status', ['draft', 'cancelled']);
        if (! empty($filters['from'])) {
            $summaryQuery->whereDate('invoices.invoice_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $summaryQuery->whereDate('invoices.invoice_date', '<=', $filters['to']);
        }
        if ($search !== '') {
            $summaryQuery->where(fn ($query) => $query->where('invoice_items.description', 'like', "%{$search}%")
                ->orWhere('invoice_items.sku', 'like', "%{$search}%")->orWhere('products.name', 'like', "%{$search}%"));
        }
        $breakdownRows = (clone $summaryQuery)
            ->select([
                'invoice_items.product_id', 'invoice_items.description', 'invoice_items.sku',
                'products.name as product_name', 'categories.name as category_name',
            ])
            ->selectRaw('COALESCE(SUM(invoice_items.quantity), 0) as quantity_sold')
            ->selectRaw('COALESCE(SUM(returned_items.returned_quantity), 0) as quantity_returned')
            ->selectRaw('COALESCE(SUM(invoice_items.tax_amount), 0) as tax')
            ->selectRaw('COALESCE(SUM(invoice_items.line_total), 0) as billed')
            ->groupBy('invoice_items.product_id', 'invoice_items.description', 'invoice_items.sku', 'products.name', 'categories.name')
            ->orderByDesc('quantity_sold')->orderBy('product_name')->get();
        $productBreakdown = $breakdownRows->map(function ($row): array {
            $sold = (float) $row->quantity_sold;
            $returned = (float) $row->quantity_returned;

            return [
                'name' => $row->product_name ?: $row->description,
                'sku' => $row->sku,
                'category' => $row->category_name ?: 'Uncategorized',
                'sold' => $sold,
                'returned' => $returned,
                'net' => $sold - $returned,
                'tax' => (float) $row->tax,
                'billed' => (float) $row->billed,
            ];
        })->values();
        $categoryBreakdown = $productBreakdown->groupBy('category')->map(function ($products, string $category): array {
            return [
                'key' => 'category-'.Str::slug($category),
                'name' => $category,
                'products_count' => $products->count(),
                'sold' => (float) $products->sum('sold'),
                'returned' => (float) $products->sum('returned'),
                'net' => (float) $products->sum('net'),
                'tax' => (float) $products->sum('tax'),
                'billed' => (float) $products->sum('billed'),
                'products' => $products->values()->all(),
            ];
        })->sortBy('name')->values();
        if ($categoryBreakdown->isNotEmpty()) {
            $categoryBreakdown->prepend([
                'key' => 'all-products', 'name' => 'All products',
                'products_count' => $productBreakdown->count(),
                'sold' => (float) $productBreakdown->sum('sold'),
                'returned' => (float) $productBreakdown->sum('returned'),
                'net' => (float) $productBreakdown->sum('net'),
                'tax' => (float) $productBreakdown->sum('tax'),
                'billed' => (float) $productBreakdown->sum('billed'),
                'products' => $productBreakdown->all(),
            ]);
        }
        $aggregates = $summaryQuery->selectRaw('COUNT(DISTINCT invoices.id) as bills, COUNT(DISTINCT invoice_items.id) as item_lines')
            ->selectRaw('COALESCE(SUM(invoice_items.quantity), 0) as quantity_sold, COALESCE(SUM(returned_items.returned_quantity), 0) as quantity_returned')
            ->selectRaw('COALESCE(SUM(invoice_items.tax_amount), 0) as tax, COALESCE(SUM(invoice_items.line_total), 0) as billed')->first();
        $summary = [
            'bills' => (int) $aggregates->bills,
            'item_lines' => (int) $aggregates->item_lines,
            'quantity_sold' => (float) $aggregates->quantity_sold,
            'quantity_returned' => (float) $aggregates->quantity_returned,
            'tax' => (float) $aggregates->tax,
            'billed' => (float) $aggregates->billed,
        ];
        $summary['net_quantity'] = $summary['quantity_sold'] - $summary['quantity_returned'];

        $billsQuery = Invoice::query()
            ->withCount('items')
            ->where('customer_id', $customer->id)
            ->whereNotNull('invoice_number')
            ->where('status', '!=', 'cancelled');
        if (! empty($filters['from'])) {
            $billsQuery->whereDate('invoice_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $billsQuery->whereDate('invoice_date', '<=', $filters['to']);
        }

        return view('customers.purchase-history', [
            'customer' => $customer,
            'bills' => $billsQuery->latest('invoice_date')->latest('id')->paginate(25, ['*'], 'bills_page')->withQueryString(),
            'items' => $historyQuery->paginate(50)->withQueryString(),
            'summary' => $summary,
            'breakdown' => $categoryBreakdown->values()->all(),
            'filters' => $filters,
            'search' => $search,
        ]);
    }

    public function update(
        UpdateCustomerRequest $request,
        Customer $customer,
        PhoneNormalizer $phones,
        BusinessSettings $settings,
        DuplicateCustomerDetector $duplicates,
        AuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validated();
        if (abs((float) ($data['opening_balance'] ?? 0) - (float) $customer->opening_balance) > 0.004 || ($data['opening_balance_type'] ?? 'debit') !== $customer->opening_balance_type) {
            throw ValidationException::withMessages(['opening_balance' => 'Opening balances are immutable after creation. Post an authorized journal voucher to adjust the account.']);
        }
        $this->enforceDuplicateReview($request, $duplicates->detect($data, $customer));
        $old = $customer->toArray();

        DB::transaction(function () use ($customer, $data, $request, $phones, $settings): void {
            $countryCode = (string) $settings->get('default_country_code', '91');
            $customer->fill([
                ...Arr::only($data, [
                    'name', 'primary_phone', 'secondary_phone', 'whatsapp_number', 'email',
                    'company_name', 'tax_id', 'category', 'opening_balance', 'opening_balance_type',
                    'credit_limit', 'notes', 'status',
                ]),
                'primary_phone_normalized' => $phones->normalize($data['primary_phone'], $countryCode),
                'secondary_phone_normalized' => $phones->normalize($data['secondary_phone'] ?? null, $countryCode),
                'whatsapp_normalized' => $phones->normalize($data['whatsapp_number'] ?? null, $countryCode),
                'updated_by' => $request->user()->id,
            ])->save();
            $this->syncAddresses($customer, $data);
            $this->syncTags($customer, $data['tags'] ?? '');
        }, 5);
        $audit->log('customer.updated', $customer, $old, $customer->fresh()->toArray());

        return redirect()->route('customers.show', $customer)->with('status', 'Customer updated.');
    }

    public function destroy(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('customers.archive'), 403);
        if ($customer->merged_into_id) {
            throw ValidationException::withMessages(['customer' => 'This customer has already been merged.']);
        }
        $audit->log('customer.archived', $customer, $customer->toArray());
        $customer->forceFill(['status' => 'archived', 'updated_by' => $request->user()->id])->save();
        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Customer archived. Financial history remains intact.');
    }

    public function note(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('customers.edit'), 403);
        $validated = $request->validate(['note' => ['required', 'string', 'max:10000']]);
        $note = $customer->notesHistory()->create(['note' => $validated['note'], 'created_by' => $request->user()->id]);
        $audit->log('customer.note_added', $customer, metadata: ['note_id' => $note->id]);

        return back()->with('status', 'Note added.');
    }

    public function duplicates(Request $request, DuplicateCustomerDetector $detector): JsonResponse
    {
        abort_unless($request->user()->can('customers.view'), 403);
        $matches = $detector->detect($request->only(['name', 'primary_phone', 'secondary_phone', 'email', 'tax_id']));

        return response()->json(['data' => $matches->map(fn (array $match): array => [
            'ulid' => $match['customer']->ulid,
            'code' => $match['customer']->customer_code,
            'name' => $match['customer']->name,
            'phone' => $match['customer']->primary_phone,
            'reasons' => $match['reasons'],
            'url' => route('customers.show', $match['customer']),
        ])->all()]);
    }

    public function lookup(Request $request, PhoneNormalizer $phones, BusinessSettings $settings): JsonResponse
    {
        abort_unless($request->user()->can('customers.view'), 403);
        $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $phone = $phones->normalize($request->string('phone'), (string) $settings->get('default_country_code', '91'));
        $customer = Customer::query()->whereNull('merged_into_id')
            ->where(fn ($query) => $query->where('primary_phone_normalized', $phone)->orWhere('secondary_phone_normalized', $phone))->first();

        return response()->json(['data' => $customer ? [
            'ulid' => $customer->ulid,
            'code' => $customer->customer_code,
            'name' => $customer->name,
            'phone' => $customer->primary_phone,
            'credit_limit' => $customer->credit_limit,
            'opening_balance' => $customer->opening_balance,
            'url' => route('customers.show', $customer),
        ] : null]);
    }

    public function search(Request $request, PhoneNormalizer $phones, BusinessSettings $settings): JsonResponse
    {
        abort_unless($request->user()->can('customers.view'), 403);
        $query = trim((string) $request->query('q'));
        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }
        $normalized = $phones->normalize($query, (string) $settings->get('default_country_code', '91'));
        $customers = Customer::query()->whereNull('merged_into_id')->where(function ($builder) use ($query, $normalized): void {
            $builder->where('name', 'like', "%{$query}%")->orWhere('customer_code', 'like', "%{$query}%")
                ->when($normalized, fn ($builder) => $builder->orWhere('primary_phone_normalized', 'like', "%{$normalized}%"));
        })->limit(10)->get();

        return response()->json(['data' => $customers->map(fn (Customer $customer): array => [
            'ulid' => $customer->ulid,
            'code' => $customer->customer_code,
            'name' => $customer->name,
            'phone' => $customer->primary_phone,
        ])]);
    }

    public function merge(Request $request, Customer $customer, CustomerMergeService $merger): RedirectResponse
    {
        abort_unless($request->user()->can('customers.merge'), 403);
        $validated = $request->validate([
            'target_customer' => ['required', 'string', 'exists:customers,ulid'],
            'reason' => ['required', 'string', 'max:2000'],
            'password' => ['required', 'current_password'],
        ]);
        $target = Customer::query()->where('ulid', $validated['target_customer'])->firstOrFail();
        $target = $merger->merge($customer, $target, $request->user()->id, $validated['reason']);

        return redirect()->route('customers.show', $target)->with('status', 'Duplicate customer merged. All related records were preserved.');
    }

    private function enforceDuplicateReview(Request $request, $matches): void
    {
        if ($matches->isEmpty()) {
            return;
        }
        if ($request->boolean('duplicate_override') && $request->user()->can('customers.merge')) {
            return;
        }
        $summary = $matches->take(4)->map(fn (array $match): string => $match['customer']->customer_code.' '.$match['customer']->name.' ('.implode(', ', $match['reasons']).')')->join('; ');
        throw ValidationException::withMessages([
            'duplicate_override' => 'Possible existing customer found: '.$summary.'. Open the existing profile or, if authorized, confirm the duplicate override.',
        ]);
    }

    private function syncAddresses(Customer $customer, array $data): void
    {
        foreach (['billing', 'shipping'] as $type) {
            $prefix = $type;
            if ($type === 'shipping' && ($data['shipping_same'] ?? false)) {
                $prefix = 'billing';
            }
            $customer->addresses()->updateOrCreate(['type' => $type], [
                'line_1' => $data[$prefix.'_line_1'] ?? null,
                'line_2' => $data[$prefix.'_line_2'] ?? null,
                'city' => $data[$prefix.'_city'] ?? null,
                'state' => $data[$prefix.'_state'] ?? null,
                'country' => $data[$prefix.'_country'] ?? 'India',
                'postal_code' => $data[$prefix.'_postal_code'] ?? null,
                'is_default' => true,
            ]);
        }
    }

    private function syncTags(Customer $customer, string $tags): void
    {
        $ids = collect(explode(',', $tags))->map(fn (string $tag): string => Str::lower(trim($tag)))
            ->filter()->unique()->take(20)->map(fn (string $name): int => Tag::query()->firstOrCreate(['name' => $name])->id)->all();
        $customer->tags()->sync($ids);
    }
}
