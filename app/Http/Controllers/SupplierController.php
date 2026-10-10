<?php

namespace App\Http\Controllers;

use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Models\FinancialYear;
use App\Models\Supplier;
use App\Services\Accounting\OpeningBalanceService;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\NumberSequenceService;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $suppliers = Supplier::query()->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
            $query->where('name', 'like', "%{$search}%")->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('supplier_code', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('tax_id', 'like', "%{$search}%");
        }))->latest()->paginate(25)->withQueryString();

        return view('suppliers.index', compact('suppliers', 'search'));
    }

    public function create(): View
    {
        return view('suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(StoreSupplierRequest $request, NumberSequenceService $sequences, PhoneNormalizer $phones, BusinessSettings $settings, AuditLogger $audit, OpeningBalanceService $openingBalances): RedirectResponse
    {
        $data = $request->validated();
        $supplier = DB::transaction(function () use ($data, $request, $sequences, $phones, $settings, $openingBalances): Supplier {
            $supplier = Supplier::query()->create([
                ...$data,
                'supplier_code' => $sequences->next('supplier', FinancialYear::query()->where('is_current', true)->value('id'), 'SUP-', 6),
                'phone_normalized' => $phones->normalize($data['phone'] ?? null, (string) $settings->get('default_country_code', '91')),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $openingBalances->supplier($supplier, $request->user()->id);

            return $supplier;
        }, 5);
        $audit->log('supplier.created', $supplier, new: $supplier->toArray());

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Supplier created.');
    }

    public function show(Supplier $supplier): View
    {
        return view('suppliers.show', compact('supplier'));
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.form', compact('supplier'));
    }

    public function update(StoreSupplierRequest $request, Supplier $supplier, PhoneNormalizer $phones, BusinessSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $old = $supplier->toArray();
        if (abs((float) ($request->validated('opening_balance') ?? 0) - (float) $supplier->opening_balance) > 0.004 || ($request->validated('opening_balance_type') ?? 'credit') !== $supplier->opening_balance_type) {
            throw ValidationException::withMessages(['opening_balance' => 'Opening balances are immutable after creation. Post an authorized journal voucher to adjust the account.']);
        }
        $supplier->fill([
            ...$request->validated(),
            'phone_normalized' => $phones->normalize($request->input('phone'), (string) $settings->get('default_country_code', '91')),
            'updated_by' => $request->user()->id,
        ])->save();
        $audit->log('supplier.updated', $supplier, $old, $supplier->toArray());

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Supplier updated.');
    }

    public function destroy(Request $request, Supplier $supplier, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.archive'), 403);
        $audit->log('supplier.archived', $supplier, $supplier->toArray());
        $supplier->forceFill(['status' => 'archived', 'updated_by' => $request->user()->id])->save();
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', 'Supplier archived. Financial history remains intact.');
    }
}
