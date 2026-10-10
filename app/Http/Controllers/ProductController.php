<?php

namespace App\Http\Controllers;

use App\Http\Requests\Products\StoreProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Services\Accounting\OpeningBalanceService;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $products = Product::query()->with(['category', 'unit', 'stockLevels'])
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")->orWhere('hsn_sac', 'like', "%{$search}%");
            }))->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->latest()->paginate(25)->withQueryString();

        return view('products.index', compact('products', 'search'));
    }

    public function create(): View
    {
        return $this->form(new Product(['type' => 'product', 'status' => 'active', 'track_inventory' => true]));
    }

    public function store(StoreProductRequest $request, InventoryService $inventory, AuditLogger $audit, OpeningBalanceService $openingBalances): RedirectResponse
    {
        $data = $request->validated();
        $product = DB::transaction(function () use ($request, $data, $inventory, $openingBalances): Product {
            $attributes = Arr::except($data, ['image', 'opening_stock', 'opening_location_id', 'opening_unit_cost']);
            $attributes['sku'] = $this->uniqueSkuForName($attributes['name']);
            if ($request->hasFile('image')) {
                $attributes['image_path'] = $request->file('image')->store('product-images', 'local');
            }
            $product = Product::query()->create([
                ...$attributes,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            if ($product->track_inventory && (float) ($data['opening_stock'] ?? 0) > 0) {
                $location = StockLocation::query()->findOrFail($data['opening_location_id']);
                $movement = $inventory->move(
                    $product, $location, 'OPENING', $data['opening_stock'],
                    $data['opening_unit_cost'] ?? $product->purchase_price,
                    'Opening stock entered during product creation', $request->user()->id,
                    reference: $product->sku,
                );
                $openingBalances->inventory($movement, $request->user()->id);
            }

            return $product;
        }, 5);
        $audit->log('product.created', $product, new: $product->toArray());

        return redirect()->route('products.show', $product)->with('status', 'Product created. Opening stock was recorded as a movement.');
    }

    public function show(Product $product): View
    {
        $product->load(['category', 'brand', 'unit', 'taxRate', 'stockLevels.location']);
        $movements = $product->stockMovements()->with(['location', 'user'])->latest('created_at')->paginate(20);

        return view('products.show', compact('product', 'movements'));
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    public function update(StoreProductRequest $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $old = $product->toArray();
        $attributes = Arr::except($request->validated(), ['image', 'opening_stock', 'opening_location_id', 'opening_unit_cost']);
        $attributes['sku'] = trim((string) $attributes['name']) !== $product->name
            ? $this->uniqueSkuForName($attributes['name'], $product)
            : $product->sku;
        if ($request->hasFile('image')) {
            $oldPath = $product->image_path;
            $attributes['image_path'] = $request->file('image')->store('product-images', 'local');
            if ($oldPath) {
                Storage::disk('local')->delete($oldPath);
            }
        }
        $product->fill([...$attributes, 'updated_by' => $request->user()->id])->save();
        $audit->log('product.updated', $product, $old, $product->toArray());

        return redirect()->route('products.show', $product)->with('status', 'Product and SKU updated. Existing bill snapshots are unchanged.');
    }

    public function destroy(Request $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('products.archive'), 403);
        if ((float) $product->stockLevels()->sum('quantity') !== 0.0) {
            throw ValidationException::withMessages(['product' => 'Adjust stock to zero before archiving this product.']);
        }
        $audit->log('product.archived', $product, $product->toArray());
        $product->forceFill(['status' => 'archived', 'updated_by' => $request->user()->id])->save();
        $product->delete();

        return redirect()->route('products.index')->with('status', 'Product archived. Historical document lines remain intact.');
    }

    public function barcode(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('products.view'), 403);
        $request->validate(['barcode' => ['required', 'string', 'max:100']]);
        $product = Product::query()->with('taxRate')->where('barcode', $request->string('barcode'))->where('status', 'active')->first();

        return response()->json(['data' => $product ? [
            'ulid' => $product->ulid, 'name' => $product->name, 'sku' => $product->sku,
            'barcode' => $product->barcode, 'sale_price' => $product->sale_price,
            'tax_rate' => $product->taxRate?->rate ?? '0.0000', 'stock' => $product->current_stock,
        ] : null]);
    }

    public function image(Request $request, Product $product): StreamedResponse
    {
        abort_unless($request->user()->can('products.view'), 403);
        abort_unless($product->image_path && Storage::disk('local')->exists($product->image_path), 404);

        return Storage::disk('local')->response($product->image_path, null, [
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function form(Product $product): View
    {
        return view('products.form', [
            'product' => $product,
            'categories' => Category::query()->where('status', 'active')->orderBy('display_order')->orderBy('name')->get(),
            'brands' => Brand::query()->where('status', 'active')->orderBy('name')->get(),
            'units' => Unit::query()->where('status', 'active')->orderBy('name')->get(),
            'taxRates' => TaxRate::query()->where('is_active', true)->orderBy('rate')->get(),
            'locations' => StockLocation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    private function uniqueSkuForName(string $name, ?Product $ignore = null): string
    {
        $base = Str::upper(Str::slug(trim($name), '-')) ?: 'ITEM';
        $base = Str::limit($base, 68, '');
        $candidate = $base;
        $suffix = 2;

        while (Product::withTrashed()->where('sku', $candidate)
            ->when($ignore, fn ($query) => $query->where('id', '!=', $ignore->id))
            ->exists()) {
            $candidate = Str::limit($base, 68 - strlen((string) $suffix), '').'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
