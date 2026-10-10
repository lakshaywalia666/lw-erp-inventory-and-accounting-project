<?php

namespace App\Http\Controllers;

use App\Http\Requests\Invoices\StoreInvoiceRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\SalesReturnItem;
use App\Models\StockLocation;
use App\Services\Audit\AuditLogger;
use App\Services\Sales\SalesInvoiceService;
use App\Services\Sales\SalesReturnService;
use App\Services\Support\AmountToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $invoices = Invoice::query()->with('customer')
            ->where('status', '!=', 'cancelled')
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            }))->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('invoice_date')->latest('id')->paginate(25)->withQueryString();

        return view('invoices.index', compact('invoices', 'search'));
    }

    public function recycleBin(Request $request): View
    {
        $invoices = Invoice::query()->with(['customer', 'cancelledBy'])
            ->where('status', 'cancelled')
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request): void {
                $search = $request->string('search');
                $query->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('cancellation_reason', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            }))
            ->latest('cancelled_at')->latest('id')->paginate(25)->withQueryString();

        return view('invoices.recycle-bin', compact('invoices'));
    }

    public function create(Request $request): View
    {
        $selected = $request->filled('customer') ? Customer::query()->where('ulid', $request->query('customer'))->first() : null;

        return $this->form(new Invoice(['invoice_date' => now()]), $selected);
    }

    public function store(StoreInvoiceRequest $request, SalesInvoiceService $service, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $token = $data['submission_token'];
        unset($data['submission_token']);
        $cacheKey = 'invoice-submission:'.hash('sha256', $request->user()->id.':'.$token);

        [$invoice, $alreadyCreated] = Cache::lock($cacheKey.':lock', 30)->block(10, function () use ($cacheKey, $data, $request, $service, $audit): array {
            $existingId = Cache::get($cacheKey.':invoice');
            if ($existingId && ($existing = Invoice::query()->find($existingId))) {
                return [$existing, true];
            }

            $invoice = $service->createDraft($data, $request->user()->id);
            Cache::put($cacheKey.':invoice', $invoice->id, now()->addDay());
            $audit->log('invoice.draft_created', $invoice, new: $invoice->toArray());
            if ($request->string('action')->toString() === 'confirm') {
                abort_unless($request->user()->can('invoices.confirm'), 403);
                $invoice = $service->confirm($invoice, $request->user()->id);
                $audit->log('invoice.confirmed', $invoice, new: ['invoice_number' => $invoice->invoice_number, 'grand_total' => $invoice->grand_total]);
            }

            return [$invoice, false];
        });

        $message = $alreadyCreated
            ? 'This bill was already created. Opening the existing bill.'
            : ($invoice->status === 'draft' ? 'Draft invoice saved.' : 'Invoice confirmed and posted.');

        return redirect()->route('invoices.show', $invoice)->with('status', $message);
    }

    public function show(Invoice $invoice, AmountToWords $words): View
    {
        abort_if($invoice->status === 'cancelled', 404);
        $invoice->load(['items.product', 'charges', 'customer']);
        $allocations = PaymentAllocation::query()->with('payment')
            ->where('allocatable_type', $invoice->getMorphClass())->where('allocatable_id', $invoice->id)->get();
        $returned = SalesReturnItem::query()->whereIn('invoice_item_id', $invoice->items->pluck('id'))->selectRaw('invoice_item_id, SUM(quantity) quantity')->groupBy('invoice_item_id')->pluck('quantity', 'invoice_item_id');
        $shareUrl = null;
        $whatsappNumber = null;
        $whatsappUrl = null;
        if ($invoice->status !== 'draft') {
            $shareUrl = URL::temporarySignedRoute('invoices.shared-pdf', now()->addDays(7), ['invoice' => $invoice]);
            $whatsappNumber = $invoice->customer->whatsapp_normalized ?: $invoice->customer->primary_phone_normalized;
            if ($whatsappNumber) {
                $message = "Hello {$invoice->customer_name}, here is your bill {$invoice->invoice_number}: {$shareUrl}";
                $whatsappUrl = 'https://wa.me/'.preg_replace('/\\D+/', '', $whatsappNumber).'?text='.rawurlencode($message);
            }
        }

        return view('invoices.show', compact('invoice', 'allocations', 'returned') + [
            'amountInWords' => $words->convert($invoice->grand_total, $invoice->pdf_settings['currency_code'] ?? 'INR'),
            'shareUrl' => $shareUrl,
            'whatsappNumber' => $whatsappNumber,
            'whatsappUrl' => $whatsappUrl,
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages(['invoice' => 'Confirmed invoices cannot be edited. Cancel, reverse or issue a credit note.']);
        }
        $invoice->load(['items', 'charges']);

        return $this->form($invoice, $invoice->customer);
    }

    public function update(StoreInvoiceRequest $request, Invoice $invoice, SalesInvoiceService $service, AuditLogger $audit): RedirectResponse
    {
        $old = $invoice->toArray();
        $invoice = $service->updateDraft($invoice, $request->validated(), $request->user()->id);
        $audit->log('invoice.draft_updated', $invoice, $old, $invoice->toArray());
        if ($request->string('action')->toString() === 'confirm') {
            abort_unless($request->user()->can('invoices.confirm'), 403);
            $invoice = $service->confirm($invoice, $request->user()->id);
            $audit->log('invoice.confirmed', $invoice);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', 'Invoice saved.');
    }

    public function confirm(Request $request, Invoice $invoice, SalesInvoiceService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.confirm'), 403);
        $invoice = $service->confirm($invoice, $request->user()->id);
        $audit->log('invoice.confirmed', $invoice);

        return back()->with('status', 'Invoice confirmed, stock updated and journal posted.');
    }

    public function cancel(Request $request, Invoice $invoice, SalesInvoiceService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.cancel'), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password']]);
        $customer = $invoice->customer;
        $invoice = $service->cancel($invoice, $request->user()->id, $validated['reason']);
        $audit->log('invoice.cancelled', $invoice, metadata: ['reason' => $validated['reason']]);

        return redirect()->route('customers.show', $customer)->with('status', 'Bill deleted from the customer sales and ledger.');
    }

    public function restore(Request $request, Invoice $invoice, SalesInvoiceService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.cancel'), 403);
        $old = $invoice->toArray();
        $invoice = $service->restore($invoice, $request->user()->id);
        $audit->log('invoice.restored', $invoice, old: $old, new: $invoice->toArray());

        return redirect()->route('invoices.show', $invoice)->with('status', 'Bill restored to sales, stock and accounting. Any earlier receipt remains customer advance until applied to a bill.');
    }

    public function bulkRecycle(Request $request, SalesInvoiceService $service): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.cancel'), 403);
        $validated = $request->validate([
            'action' => ['required', Rule::in(['restore', 'delete'])],
            'all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['required', 'string', 'distinct'],
            'password' => ['nullable', 'current_password'],
        ]);
        $all = $request->boolean('all');
        $ids = array_values(array_filter($validated['ids'] ?? []));
        if (! $all && $ids === []) {
            throw ValidationException::withMessages(['ids' => 'Select at least one bill.']);
        }
        if ($validated['action'] === 'delete') {
            $request->validate(['password' => ['required', 'current_password']]);
        }

        $query = Invoice::query()->where('status', 'cancelled');
        if (! $all) {
            $query->whereIn('ulid', $ids);
        }
        $invoices = $query->orderBy('id')->get();
        if (! $all && $invoices->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'One or more selected bills are no longer in the recycle bin. Refresh and try again.']);
        }
        if ($invoices->isEmpty()) {
            return back()->with('status', 'There are no deleted bills to process.');
        }

        foreach ($invoices as $invoice) {
            if ($validated['action'] === 'restore') {
                $service->restore($invoice, $request->user()->id);
            } else {
                $service->forceDelete($invoice);
            }
        }

        $verb = $validated['action'] === 'restore' ? 'restored' : 'permanently deleted';

        return back()->with('status', count($invoices).' bill(s) '.$verb.'.');
    }

    public function returnItems(Request $request, Invoice $invoice, SalesReturnService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.return'), 403);
        $validated = $request->validate([
            'return_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array'], 'items.*.invoice_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $return = $service->create($invoice, $validated['items'], $validated['return_date'], $validated['reason'], $request->user()->id);
        $audit->log('invoice.return_created', $return, new: $return->toArray());

        return back()->with('status', "Sales return {$return->return_number} and credit note created.");
    }

    public function pdf(Request $request, Invoice $invoice, AmountToWords $words): Response
    {
        abort_if($invoice->status === 'cancelled', 404);

        return $this->renderPdf($request, $invoice, $words);
    }

    public function sharedPdf(Request $request, Invoice $invoice, AmountToWords $words): Response
    {
        abort_if(in_array($invoice->status, ['draft', 'cancelled'], true), 404);

        return $this->renderPdf($request, $invoice, $words);
    }

    private function renderPdf(Request $request, Invoice $invoice, AmountToWords $words): Response
    {
        $invoice->load(['items', 'charges', 'customer']);
        $assets = [];
        foreach (['logo_path' => 'public', 'signature_path' => 'local', 'stamp_path' => 'local', 'upi_qr_path' => 'local'] as $key => $disk) {
            $path = $invoice->pdf_settings[$key] ?? null;
            $assets[$key] = $path && Storage::disk($disk)->exists($path) ? Storage::disk($disk)->path($path) : null;
        }
        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice, 'assets' => $assets,
            'amountInWords' => $words->convert($invoice->grand_total, $invoice->pdf_settings['currency_code'] ?? 'INR'),
        ])->setPaper('a4');
        $filename = ($invoice->invoice_number ?: 'draft-'.$invoice->ulid).'.pdf';

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    private function form(Invoice $invoice, ?Customer $selected): View
    {
        $products = Product::query()->with(['taxRate', 'unit'])->where('status', 'active')->orderBy('name')->limit(1000)->get();

        return view('invoices.form', [
            'invoice' => $invoice, 'selectedCustomer' => $selected,
            'submissionToken' => $invoice->exists ? null : (string) Str::uuid(),
            'customers' => Customer::query()->whereNull('merged_into_id')->where('status', 'active')->orderBy('name')->limit(1000)->get(),
            'products' => $products,
            'locations' => StockLocation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }
}
