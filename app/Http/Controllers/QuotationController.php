<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\StockLocation;
use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\NumberSequenceService;
use App\Services\Money\MoneyCalculator;
use App\Services\Sales\SalesInvoiceService;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\AmountToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $quotations = Quotation::query()->with('customer')->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
            $query->where('quotation_number', 'like', "%{$search}%")->orWhere('customer_name', 'like', "%{$search}%")->orWhere('customer_phone', 'like', "%{$search}%");
        }))->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))->latest('document_date')->paginate(25)->withQueryString();

        return view('quotations.index', compact('quotations', 'search'));
    }

    public function create(Request $request): View
    {
        $selected = $request->filled('customer') ? Customer::query()->where('ulid', $request->query('customer'))->first() : null;

        return $this->form(new Quotation(['document_date' => now(), 'valid_until' => now()->addDays(15)]), $selected);
    }

    public function store(Request $request, MoneyCalculator $calculator, JournalService $journals, NumberSequenceService $sequences, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('quotations.create'), 403);
        $quotation = $this->save(new Quotation, $this->validated($request), $request->user()->id, $calculator, $journals, $sequences);
        $audit->log('quotation.created', $quotation, new: $quotation->toArray());

        return redirect()->route('quotations.show', $quotation)->with('status', 'Quotation created.');
    }

    public function show(Quotation $quotation, AmountToWords $words, BusinessSettings $settings): View
    {
        $quotation->load(['customer', 'items.product', 'convertedInvoice']);

        return view('quotations.show', ['quotation' => $quotation, 'amountInWords' => $words->convert($quotation->grand_total, $settings->get('currency_code', 'INR'))]);
    }

    public function edit(Quotation $quotation): View
    {
        if (! in_array($quotation->status, ['open', 'accepted'], true)) {
            throw ValidationException::withMessages(['quotation' => 'Only open or accepted quotations can be edited.']);
        }
        $quotation->load('items');

        return $this->form($quotation, $quotation->customer);
    }

    public function update(Request $request, Quotation $quotation, MoneyCalculator $calculator, JournalService $journals, NumberSequenceService $sequences, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('quotations.edit'), 403);
        $old = $quotation->toArray();
        $quotation = $this->save($quotation, $this->validated($request), $request->user()->id, $calculator, $journals, $sequences);
        $audit->log('quotation.updated', $quotation, $old, $quotation->toArray());

        return redirect()->route('quotations.show', $quotation)->with('status', 'Quotation updated.');
    }

    public function convert(Request $request, Quotation $quotation, SalesInvoiceService $sales, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('quotations.convert'), 403);
        $invoice = DB::transaction(function () use ($quotation, $sales, $request) {
            $quotation = Quotation::query()->with('items.product')->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($quotation->status, ['open', 'accepted'], true) || $quotation->converted_invoice_id) {
                throw ValidationException::withMessages(['quotation' => 'This quotation cannot be converted again.']);
            }
            $location = StockLocation::query()->where('is_default', true)->where('is_active', true)->first() ?? StockLocation::query()->where('is_active', true)->first();
            $items = $quotation->items->map(fn ($item) => [
                'product_id' => $item->product_id, 'stock_location_id' => $item->product?->track_inventory ? $location?->id : null,
                'description' => $item->description, 'quantity' => $item->quantity, 'rate' => $item->rate,
                'discount_type' => (float) $item->discount_amount > 0 ? 'flat' : null, 'discount_value' => $item->discount_amount,
                'tax_rate' => $item->tax_rate, 'tax_inclusive' => $item->product?->taxRate?->is_inclusive ?? false,
            ])->all();
            $invoice = $sales->createDraft(['customer_id' => $quotation->customer_id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'reference' => $quotation->quotation_number, 'notes' => $quotation->notes, 'terms' => $quotation->terms, 'items' => $items], $request->user()->id);
            $quotation->update(['status' => 'converted', 'converted_invoice_id' => $invoice->id]);

            return $invoice;
        }, 5);
        $audit->log('quotation.converted', $quotation, metadata: ['invoice_ulid' => $invoice->ulid]);

        return redirect()->route('invoices.edit', $invoice)->with('status', 'Quotation converted to a draft invoice. Review stock locations, then confirm.');
    }

    public function cancel(Request $request, Quotation $quotation, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('quotations.cancel'), 403);
        $request->validate(['password' => ['required', 'current_password']]);
        if ($quotation->status === 'converted') {
            throw ValidationException::withMessages(['quotation' => 'A converted quotation cannot be cancelled.']);
        }
        $quotation->update(['status' => 'cancelled']);
        $audit->log('quotation.cancelled', $quotation);

        return back()->with('status', 'Quotation cancelled.');
    }

    public function pdf(Request $request, Quotation $quotation, AmountToWords $words, BusinessSettings $settings): Response
    {
        $quotation->load(['items', 'customer']);
        $pdf = Pdf::loadView('pdf.quotation', ['quotation' => $quotation, 'amountInWords' => $words->convert($quotation->grand_total, $settings->get('currency_code', 'INR'))])->setPaper('a4');

        return $request->boolean('download') ? $pdf->download($quotation->quotation_number.'.pdf') : $pdf->stream($quotation->quotation_number.'.pdf');
    }

    private function form(Quotation $quotation, ?Customer $selected): View
    {
        return view('quotations.form', ['quotation' => $quotation, 'selectedCustomer' => $selected, 'customers' => Customer::query()->where('status', 'active')->whereNull('merged_into_id')->orderBy('name')->get(), 'products' => Product::query()->with('taxRate')->where('status', 'active')->orderBy('name')->get()]);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['document_type' => ['required', Rule::in(['quotation', 'proforma', 'delivery_challan', 'sales_order'])], 'document_date' => ['required', 'date'], 'valid_until' => ['nullable', 'date', 'after_or_equal:document_date'], 'customer_id' => ['required', 'integer', 'exists:customers,id'], 'billing_address' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:5000'], 'terms' => ['nullable', 'string', 'max:5000'], 'items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product_id' => ['required', 'integer', 'exists:products,id'], 'items.*.description' => ['nullable', 'string', 'max:500'], 'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.rate' => ['required', 'numeric', 'min:0'], 'items.*.discount_type' => ['nullable', Rule::in(['percentage', 'flat'])], 'items.*.discount_value' => ['nullable', 'numeric', 'min:0']]);
    }

    private function save(Quotation $quotation, array $data, int $userId, MoneyCalculator $calculator, JournalService $journals, NumberSequenceService $sequences): Quotation
    {
        return DB::transaction(function () use ($quotation, $data, $userId, $calculator, $journals, $sequences): Quotation {
            if ($quotation->exists && ! in_array($quotation->status, ['open', 'accepted'], true)) {
                throw ValidationException::withMessages(['quotation' => 'This quotation is no longer editable.']);
            }
            $customer = Customer::query()->with('addresses')->findOrFail($data['customer_id']);
            $year = $journals->openFinancialYear($data['document_date']);
            $inputs = [];
            $products = [];
            foreach ($data['items'] as $item) {
                $product = Product::query()->with('taxRate')->findOrFail($item['product_id']);
                $inputs[] = ['product_id' => $product->id, 'description' => $item['description'] ?? $product->name, 'quantity' => $item['quantity'], 'rate' => $item['rate'], 'discount_type' => $item['discount_type'] ?? null, 'discount_value' => $item['discount_value'] ?? 0, 'tax_rate' => $product->taxRate?->rate ?? 0, 'tax_inclusive' => $product->taxRate?->is_inclusive ?? false];
                $products[] = $product;
            }
            $totals = $calculator->invoice($inputs, taxMode: 'standard');
            if (! $quotation->exists) {
                $quotation->quotation_number = $sequences->next('quotation', $year->id, 'QUO-', 6);
            }
            $quotation->fill(['document_type' => $data['document_type'], 'document_date' => $data['document_date'], 'valid_until' => $data['valid_until'] ?? null, 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_phone' => $customer->primary_phone, 'billing_address' => $data['billing_address'] ?? collect(optional($customer->addresses->firstWhere('type', 'billing'))->only(['line_1', 'line_2', 'city', 'state', 'postal_code', 'country']))->filter()->join("\n"), 'customer_tax_id' => $customer->tax_id, 'status' => $quotation->status ?: 'open', 'subtotal' => $totals['subtotal'], 'discount_total' => BigDecimal::of($totals['item_discount'])->plus($totals['invoice_discount']), 'tax_total' => $totals['tax_total'], 'grand_total' => $totals['grand_total'], 'notes' => $data['notes'] ?? null, 'terms' => $data['terms'] ?? null, 'created_by' => $quotation->created_by ?: $userId])->save();
            $quotation->items()->delete();
            foreach ($totals['items'] as $index => $item) {
                $product = $products[$index];
                $quotation->items()->create(['product_id' => $product->id, 'description' => $item['description'], 'sku' => $product->sku, 'quantity' => $item['quantity'], 'rate' => $item['rate'], 'discount_amount' => BigDecimal::of($item['discount_amount'])->plus($item['invoice_discount_share']), 'tax_rate' => $item['tax_rate'], 'tax_amount' => $item['tax_amount'], 'line_total' => $item['line_total']]);
            }

            return $quotation->fresh(['items.product', 'customer']);
        }, 5);
    }
}
