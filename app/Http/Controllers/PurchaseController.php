<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturnItem;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Services\Audit\AuditLogger;
use App\Services\Purchases\PurchaseReturnService;
use App\Services\Purchases\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $purchases = Purchase::query()->with('supplier')
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('purchase_number', 'like', "%{$search}%")
                    ->orWhere('supplier_invoice_number', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%");
            }))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('purchase_date')->latest('id')->paginate(25)->withQueryString();

        return view('purchases.index', compact('purchases', 'search'));
    }

    public function create(Request $request): View
    {
        $selected = $request->filled('supplier') ? Supplier::query()->where('ulid', $request->query('supplier'))->first() : null;

        return $this->form(new Purchase(['purchase_date' => now()]), $selected);
    }

    public function store(Request $request, PurchaseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('purchases.create'), 403);
        $data = $this->validated($request);
        $purchase = $service->createDraft($data, $request->user()->id);
        $audit->log('purchase.draft_created', $purchase, new: $purchase->toArray());
        if ($request->string('action')->toString() === 'confirm') {
            abort_unless($request->user()->can('purchases.confirm'), 403);
            $purchase = $service->confirm($purchase, $request->user()->id);
            $audit->log('purchase.confirmed', $purchase);
        }

        return redirect()->route('purchases.show', $purchase)->with('status', $purchase->status === 'draft' ? 'Draft purchase saved.' : 'Purchase confirmed, stock received and journal posted.');
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'items.product', 'items.location']);
        $returned = PurchaseReturnItem::query()->whereIn('purchase_item_id', $purchase->items->pluck('id'))->selectRaw('purchase_item_id, SUM(quantity) quantity')->groupBy('purchase_item_id')->pluck('quantity', 'purchase_item_id');

        return view('purchases.show', compact('purchase', 'returned'));
    }

    public function edit(Purchase $purchase): View
    {
        if ($purchase->status !== 'draft') {
            throw ValidationException::withMessages(['purchase' => 'Confirmed purchases cannot be edited.']);
        }
        $purchase->load('items');

        return $this->form($purchase, $purchase->supplier);
    }

    public function update(Request $request, Purchase $purchase, PurchaseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('purchases.edit'), 403);
        $old = $purchase->toArray();
        $purchase = $service->updateDraft($purchase, $this->validated($request), $request->user()->id);
        $audit->log('purchase.draft_updated', $purchase, $old, $purchase->toArray());
        if ($request->string('action')->toString() === 'confirm') {
            abort_unless($request->user()->can('purchases.confirm'), 403);
            $purchase = $service->confirm($purchase, $request->user()->id);
            $audit->log('purchase.confirmed', $purchase);
        }

        return redirect()->route('purchases.show', $purchase)->with('status', 'Purchase saved.');
    }

    public function confirm(Request $request, Purchase $purchase, PurchaseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('purchases.confirm'), 403);
        $purchase = $service->confirm($purchase, $request->user()->id);
        $audit->log('purchase.confirmed', $purchase);

        return back()->with('status', 'Purchase confirmed, stock received and journal posted.');
    }

    public function cancel(Request $request, Purchase $purchase, PurchaseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('purchases.cancel'), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password']]);
        $purchase = $service->cancel($purchase, $request->user()->id, $validated['reason']);
        $audit->log('purchase.cancelled', $purchase, metadata: ['reason' => $validated['reason']]);

        return back()->with('status', 'Purchase cancelled, inventory removed and accounting reversed.');
    }

    public function returnItems(Request $request, Purchase $purchase, PurchaseReturnService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('purchases.return'), 403);
        $validated = $request->validate([
            'return_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array'], 'items.*.purchase_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $return = $service->create($purchase, $validated['items'], $validated['return_date'], $validated['reason'], $request->user()->id);
        $audit->log('purchase.return_created', $return, new: $return->toArray());

        return back()->with('status', "Purchase return {$return->return_number} posted.");
    }

    private function form(Purchase $purchase, ?Supplier $selected): View
    {
        return view('purchases.form', [
            'purchase' => $purchase, 'selectedSupplier' => $selected,
            'suppliers' => Supplier::query()->where('status', 'active')->orderBy('name')->limit(1000)->get(),
            'products' => Product::query()->with('taxRate')->where('status', 'active')->orderBy('name')->limit(1000)->get(),
            'locations' => StockLocation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['required', 'date'], 'due_date' => ['nullable', 'date', 'after_or_equal:purchase_date'],
            'additional_charge' => ['nullable', 'numeric', 'min:0'], 'round_off' => ['nullable', 'numeric', 'between:-99.99,99.99'],
            'notes' => ['nullable', 'string', 'max:5000'], 'action' => ['required', Rule::in(['draft', 'confirm'])],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.stock_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.rate' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
