<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\StockLocation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(): View
    {
        return view('catalog.index', [
            'categories' => Category::query()->with('parent')->withCount('children')->orderBy('display_order')->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'units' => Unit::query()->with('baseUnit')->orderBy('name')->get(),
            'taxRates' => TaxRate::query()->orderBy('rate')->get(),
            'locations' => StockLocation::query()->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function category(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('products.create'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:categories,code'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'display_order' => ['nullable', 'integer', 'between:0,65535'],
        ]);
        $category = Category::query()->create([...$validated, 'status' => 'active']);
        $audit->log('category.created', $category, new: $category->toArray());

        return back()->with('status', 'Category created.');
    }

    public function unit(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('products.create'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:units,name'],
            'symbol' => ['required', 'string', 'max:20', 'unique:units,symbol'],
            'base_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'conversion_factor' => ['nullable', 'numeric', 'gt:0'],
            'decimal_places' => ['required', 'integer', 'between:0,4'],
        ]);
        if (($validated['base_unit_id'] ?? null) && ! ($validated['conversion_factor'] ?? null)) {
            throw ValidationException::withMessages(['conversion_factor' => 'Enter the number of base units in this unit.']);
        }
        $unit = Unit::query()->create([...$validated, 'status' => 'active']);
        $audit->log('unit.created', $unit, new: $unit->toArray());

        return back()->with('status', 'Unit created.');
    }

    public function brand(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('products.create'), 403);
        $validated = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:brands,name']]);
        $brand = Brand::query()->create([...$validated, 'status' => 'active']);
        $audit->log('brand.created', $brand, new: $brand->toArray());

        return back()->with('status', 'Brand created.');
    }

    public function taxRate(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.edit'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:tax_rates,name'],
            'rate' => ['required', 'numeric', 'between:0,100'],
            'cgst_rate' => ['nullable', 'numeric', 'between:0,100'],
            'sgst_rate' => ['nullable', 'numeric', 'between:0,100'],
            'igst_rate' => ['nullable', 'numeric', 'between:0,100'],
            'is_inclusive' => ['nullable', 'boolean'],
            'is_exempt' => ['nullable', 'boolean'],
        ]);
        $taxRate = TaxRate::query()->create([
            ...$validated,
            'cgst_rate' => $validated['cgst_rate'] ?? 0,
            'sgst_rate' => $validated['sgst_rate'] ?? 0,
            'igst_rate' => $validated['igst_rate'] ?? $validated['rate'],
            'is_inclusive' => $request->boolean('is_inclusive'),
            'is_exempt' => $request->boolean('is_exempt'),
            'is_active' => true,
        ]);
        $audit->log('tax_rate.created', $taxRate, new: $taxRate->toArray());

        return back()->with('status', 'Tax rate created.');
    }

    public function location(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('inventory.adjust'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:stock_locations,name'],
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:stock_locations,code'],
            'address' => ['nullable', 'string', 'max:2000'],
        ]);
        $location = StockLocation::query()->create([...$validated, 'is_active' => true, 'is_default' => false]);
        $audit->log('stock_location.created', $location, new: $location->toArray());

        return back()->with('status', 'Stock location created.');
    }
}
