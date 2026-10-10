<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request, PhoneNormalizer $phones, BusinessSettings $settings): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $q = trim((string) $request->query('q'));
        $like = '%'.$q.'%';
        $normalized = $phones->normalize($q, (string) $settings->get('default_country_code', '91'));
        $results = collect();

        if ($request->user()->can('customers.view')) {
            Customer::query()->whereNull('merged_into_id')->where(function ($query) use ($like, $normalized): void {
                $query->where('name', 'like', $like)->orWhere('customer_code', 'like', $like)->orWhere('company_name', 'like', $like)
                    ->orWhere('email', 'like', $like)->when($normalized, fn ($query) => $query->orWhere('primary_phone_normalized', 'like', "%{$normalized}%"));
            })->limit(8)->get()->each(fn ($item) => $results->push($this->result('Customer', $item->name, $item->customer_code.' · '.$item->primary_phone, route('customers.show', $item))));
        }
        if ($request->user()->can('invoices.view')) {
            Invoice::query()->where('status', '!=', 'cancelled')->where(function ($query) use ($like, $q): void {
                $query->where('invoice_number', 'like', $like)->orWhere('customer_name', 'like', $like)->orWhere('customer_phone', 'like', $like);
                if (is_numeric($q)) {
                    $query->orWhere('grand_total', $q)->orWhere('balance_due', $q);
                }
            })->limit(8)->get()->each(fn ($item) => $results->push($this->result('Invoice', $item->invoice_number ?: 'Draft invoice', $item->customer_name.' · '.$settings->get('currency_symbol').number_format((float) $item->grand_total, 2), route('invoices.show', $item))));
        }
        if ($request->user()->can('products.view')) {
            Product::query()->where(function ($query) use ($like, $q): void {
                $query->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', 'like', $like)->orWhere('hsn_sac', 'like', $like);
                if (is_numeric($q)) {
                    $query->orWhere('sale_price', $q)->orWhere('purchase_price', $q);
                }
            })->limit(8)->get()->each(fn ($item) => $results->push($this->result('Product', $item->name, ($item->sku ?: 'No SKU').' · '.$settings->get('currency_symbol').$item->sale_price, route('products.show', $item))));
        }
        if ($request->user()->can('payments.view')) {
            Payment::query()->with('customer')->where('type', 'received')->where('status', 'confirmed')->where(function ($query) use ($like, $q): void {
                $query->where('receipt_number', 'like', $like)->orWhere('reference', 'like', $like)
                    ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', $like));
                if (is_numeric($q)) {
                    $query->orWhere('amount', $q);
                }
            })->limit(8)->get()->each(fn ($item) => $results->push($this->result('Payment', $item->receipt_number, $item->customer?->name.' · '.$settings->get('currency_symbol').$item->amount, route('payments.show', $item))));
        }
        if ($request->user()->can('accounting.view')) {
            Account::query()->where('name', 'like', $like)->orWhere('code', 'like', $like)->limit(8)->get()->each(fn ($item) => $results->push($this->result('Account', $item->code.' · '.$item->name, str($item->type)->headline()->toString(), route('accounting.index'))));
        }

        return response()->json(['data' => $results->take(40)->values()]);
    }

    private function result(string $type, string $title, string $subtitle, string $url): array
    {
        return compact('type', 'title', 'subtitle', 'url');
    }
}
