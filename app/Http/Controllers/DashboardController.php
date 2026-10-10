<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StockLevel;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('dashboard', [
            'todaySales' => Invoice::query()->whereDate('invoice_date', now()->toDateString())->whereNotIn('status', ['draft', 'cancelled'])->sum('grand_total'),
            'todayCollections' => Payment::query()->whereDate('payment_date', now()->toDateString())->where('type', 'received')->where('status', 'confirmed')->sum('amount'),
            'totalReceivables' => Invoice::query()->where('balance_due', '>', 0)->whereNotIn('status', ['draft', 'cancelled', 'returned'])->sum('balance_due'),
            'openInvoices' => Invoice::query()->where('balance_due', '>', 0)->whereNotIn('status', ['draft', 'cancelled', 'returned'])->count(),
            'lowStockCount' => StockLevel::query()->whereHas('product', fn ($query) => $query->where('track_inventory', true)->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'))->count(),
            'recentInvoices' => Invoice::query()->with('customer')->whereNotIn('status', ['draft', 'cancelled'])->latest('invoice_date')->limit(8)->get(),
        ]);
    }
}
