<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Services\Accounting\OpeningBalanceService;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $lowStock = fn ($query) => $query->whereRaw(
            '(SELECT COALESCE(SUM(stock_levels.quantity), 0) FROM stock_levels WHERE stock_levels.product_id = products.id) <= products.reorder_level'
        );
        $products = Product::query()->where('track_inventory', true)->where('type', 'product')
            ->with(['unit', 'stockLevels.location'])->withSum('stockLevels', 'quantity')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
            ->when($request->boolean('low_stock'), $lowStock)
            ->orderBy('name')->paginate(25)->withQueryString();
        $stockValue = StockLevel::query()->sum(DB::raw('quantity * average_cost'));
        $lowStockCount = Product::query()->where('track_inventory', true)->where('type', 'product')
            ->where($lowStock)->count();

        return view('inventory.index', compact('products', 'search', 'stockValue', 'lowStockCount'));
    }

    public function movements(Request $request): View
    {
        $invoiceType = (new Invoice)->getMorphClass();
        $movements = StockMovement::query()->with(['product', 'location', 'user'])
            ->where(function ($query) use ($invoiceType): void {
                $query->whereNull('source_type')
                    ->orWhere(function ($query) use ($invoiceType): void {
                        $query->where('source_type', '!=', $invoiceType)
                            ->orWhereNotIn('source_id', Invoice::query()->where('status', 'cancelled')->select('id'));
                    });
            })
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->filled('product'), fn ($query) => $query->whereHas('product', fn ($query) => $query->where('name', 'like', '%'.$request->string('product').'%')))
            ->latest('created_at')->paginate(30)->withQueryString();

        return view('inventory.movements', compact('movements'));
    }

    public function adjustForm(Request $request): View
    {
        return view('inventory.adjust', [
            'products' => Product::query()->where('track_inventory', true)->where('type', 'product')->where('status', 'active')->orderBy('name')->get(),
            'locations' => StockLocation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'selectedProduct' => $request->query('product'),
        ]);
    }

    public function adjust(Request $request, InventoryService $inventory, AuditLogger $audit, OpeningBalanceService $openingBalances): RedirectResponse
    {
        abort_unless($request->user()->can('inventory.adjust'), 403);
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'stock_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'adjustment_type' => ['required', Rule::in(['ADJUSTMENT_PLUS', 'ADJUSTMENT_MINUS', 'DAMAGED', 'LOST'])],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $product = Product::query()->findOrFail($validated['product_id']);
        $location = StockLocation::query()->findOrFail($validated['stock_location_id']);
        $negative = in_array($validated['adjustment_type'], ['ADJUSTMENT_MINUS', 'DAMAGED', 'LOST'], true);
        $quantity = $negative ? '-'.$validated['quantity'] : $validated['quantity'];
        $movement = DB::transaction(function () use ($inventory, $product, $location, $validated, $quantity, $request, $openingBalances) {
            $movement = $inventory->move($product, $location, $validated['adjustment_type'], $quantity, $validated['unit_cost'] ?? null, $validated['reason'], $request->user()->id);
            $openingBalances->inventoryAdjustment($movement, $request->user()->id);

            return $movement;
        }, 5);
        $audit->log('inventory.adjusted', $movement, metadata: [
            'product' => $product->name, 'location' => $location->name,
            'quantity_change' => $movement->quantity_change, 'reason' => $validated['reason'],
        ]);

        return redirect()->route('inventory.movements')->with('status', 'Stock adjustment recorded.');
    }

    public function transferForm(): View
    {
        return view('inventory.transfer', [
            'products' => Product::query()->where('track_inventory', true)->where('type', 'product')->where('status', 'active')->orderBy('name')->get(),
            'locations' => StockLocation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function transfer(Request $request, InventoryService $inventory, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('inventory.transfer'), 403);
        $validated = $request->validate([
            'from_location_id' => ['required', 'integer', 'exists:stock_locations,id', 'different:to_location_id'],
            'to_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'transfer_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        $transfer = $inventory->transfer(
            StockLocation::query()->findOrFail($validated['from_location_id']),
            StockLocation::query()->findOrFail($validated['to_location_id']),
            $validated['items'], $validated['transfer_date'], $validated['notes'] ?? '', $request->user()->id,
        );
        $audit->log('inventory.transferred', $transfer, new: $transfer->toArray());

        return redirect()->route('inventory.movements')->with('status', "Transfer {$transfer->transfer_number} completed.");
    }
}
