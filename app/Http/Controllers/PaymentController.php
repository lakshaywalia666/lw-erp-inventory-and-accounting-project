<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerLedgerService;
use App\Services\Payments\PaymentService;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\AmountToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $payments = Payment::query()->with(['customer', 'method'])
            ->where('type', 'received')
            ->where('status', 'confirmed')
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request): void {
                $search = $request->string('search');
                $query->where('receipt_number', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }))->latest('payment_date')->latest('id')->paginate(25)->withQueryString();

        return view('payments.index', compact('payments'));
    }

    public function recycleBin(Request $request): View
    {
        $payments = Payment::query()->with(['customer', 'method', 'cancelledBy'])
            ->where('type', 'received')
            ->where('status', 'cancelled')
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request): void {
                $search = $request->string('search');
                $query->where('receipt_number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('cancellation_reason', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }))
            ->latest('cancelled_at')->latest('id')->paginate(25)->withQueryString();

        return view('payments.recycle-bin', compact('payments'));
    }

    public function create(Request $request, CustomerLedgerService $ledger): View
    {
        $selected = $request->filled('customer') ? Customer::query()->where('ulid', $request->query('customer'))->first() : null;
        $customers = Customer::query()->whereNull('merged_into_id')->where('status', 'active')->orderBy('name')->limit(1000)->get();
        $openInvoices = $selected ? Invoice::query()->where('customer_id', $selected->id)->whereIn('status', ['confirmed', 'partially_paid', 'overdue', 'partially_returned'])->where('balance_due', '>', 0)->orderBy('invoice_date')->get() : collect();

        return view('payments.form', [
            'selectedCustomer' => $selected, 'customers' => $customers, 'openInvoices' => $openInvoices,
            'customerBalance' => $selected ? $ledger->balance($selected) : 0.0,
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('name')->get(),
            'bankAccounts' => BankAccount::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PaymentService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('payments.create'), 403);
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'payment_date' => ['required', 'date'], 'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'reference' => ['nullable', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $method = PaymentMethod::query()->findOrFail($validated['payment_method_id']);
        if ($method->requires_reference && blank($validated['reference'] ?? null)) {
            return back()->withInput()->withErrors(['reference' => 'A reference is required for this payment method.']);
        }
        $payment = $service->receiveAutomatically($validated, $request->user()->id);
        $audit->log('payment.received', $payment, new: $payment->toArray());

        return redirect()->route('payments.show', $payment)->with('status', 'Payment received and posted.');
    }

    public function createSupplier(Request $request): View
    {
        $selected = $request->filled('supplier') ? Supplier::query()->where('ulid', $request->query('supplier'))->first() : null;
        $suppliers = Supplier::query()->where('status', 'active')->orderBy('name')->limit(1000)->get();
        $openPurchases = $selected ? Purchase::query()->where('supplier_id', $selected->id)->whereIn('status', ['confirmed', 'partially_paid', 'partially_returned'])->where('balance_due', '>', 0)->orderBy('purchase_date')->get() : collect();

        return view('payments.supplier-form', [
            'selectedSupplier' => $selected, 'suppliers' => $suppliers, 'openPurchases' => $openPurchases,
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('name')->get(),
            'bankAccounts' => BankAccount::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function storeSupplier(Request $request, PaymentService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('payments.create'), 403);
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'], 'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'], 'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'], 'reference' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'], 'allocations' => ['nullable', 'array'],
            'allocations.*.purchase_id' => ['required', 'integer', 'exists:purchases,id'], 'allocations.*.amount' => ['nullable', 'numeric', 'min:0'],
        ]);
        $method = PaymentMethod::query()->findOrFail($validated['payment_method_id']);
        if ($method->requires_reference && blank($validated['reference'] ?? null)) {
            return back()->withInput()->withErrors(['reference' => 'A reference is required for this payment method.']);
        }
        $payment = $service->paySupplier($validated, $validated['allocations'] ?? [], $request->user()->id);
        $audit->log('supplier_payment.paid', $payment, new: $payment->toArray());

        return redirect()->route('payments.show', $payment)->with('status', 'Supplier payment posted.');
    }

    public function show(Payment $payment, AmountToWords $words, BusinessSettings $settings): View
    {
        abort_unless($payment->status === 'confirmed', 404);
        $payment->load(['customer', 'method', 'bankAccount', 'allocations.allocatable']);

        return view('payments.show', [
            'payment' => $payment,
            'amountInWords' => $words->convert($payment->amount, $settings->get('currency_code', 'INR')),
        ]);
    }

    public function cancel(Request $request, Payment $payment, PaymentService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('payments.cancel'), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password']]);
        $customer = $payment->customer;
        $payment = $service->cancel($payment, $request->user()->id, $validated['reason']);
        $audit->log('payment.cancelled', $payment, metadata: ['reason' => $validated['reason']]);

        return $customer
            ? redirect()->route('customers.show', $customer)->with('status', 'Payment removed everywhere and moved to the Recycle Bin.')
            : redirect()->route('payments.index')->with('status', 'Payment moved to the Recycle Bin.');
    }

    public function restore(Request $request, Payment $payment, PaymentService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('payments.cancel'), 403);
        $old = $payment->toArray();
        $payment = $service->restore($payment, $request->user()->id);
        $audit->log('payment.restored', $payment, old: $old, new: $payment->toArray());

        return redirect()->route('payments.show', $payment)->with('status', 'Payment restored to the customer ledger and accounting balance.');
    }

    public function bulkRecycle(Request $request, PaymentService $service): RedirectResponse
    {
        abort_unless($request->user()->can('payments.cancel'), 403);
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
            throw ValidationException::withMessages(['ids' => 'Select at least one payment.']);
        }
        if ($validated['action'] === 'delete') {
            $request->validate(['password' => ['required', 'current_password']]);
        }

        $query = Payment::query()->where('type', 'received')->where('status', 'cancelled');
        if (! $all) {
            $query->whereIn('ulid', $ids);
        }
        $payments = $query->orderBy('id')->get();
        if (! $all && $payments->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'One or more selected payments are no longer in the recycle bin. Refresh and try again.']);
        }
        if ($payments->isEmpty()) {
            return back()->with('status', 'There are no deleted payments to process.');
        }

        foreach ($payments as $payment) {
            if ($validated['action'] === 'restore') {
                $service->restore($payment, $request->user()->id);
            } else {
                $service->forceDelete($payment);
            }
        }

        $verb = $validated['action'] === 'restore' ? 'restored' : 'permanently deleted';

        return back()->with('status', count($payments).' payment(s) '.$verb.'.');
    }

    public function pdf(Request $request, Payment $payment, AmountToWords $words, BusinessSettings $settings): Response
    {
        abort_unless($payment->status === 'confirmed', 404);
        $payment->load(['customer', 'method', 'bankAccount', 'allocations.allocatable']);
        $pdf = Pdf::loadView('pdf.receipt', [
            'payment' => $payment,
            'amountInWords' => $words->convert($payment->amount, $settings->get('currency_code', 'INR')),
        ])->setPaper('a4');
        $filename = $payment->receipt_number.'.pdf';

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }
}
