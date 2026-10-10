<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Audit\AuditLogger;
use App\Services\Exports\WorkbookExportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataExportController extends Controller
{
    public function customer(Request $request, Customer $customer, WorkbookExportService $exports, AuditLogger $audit): BinaryFileResponse
    {
        abort_unless($request->user()->can('customers.export'), 403);
        $dates = $this->dates($request);
        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;
        $path = $exports->customer($customer, $from, $to);
        $audit->log('customer.complete_exported', $customer, metadata: ['format' => 'xlsx', 'from' => $from, 'to' => $to]);

        $period = $from || $to ? ($from ?: 'start').'-to-'.($to ?: 'today') : 'all-time';

        return response()->download($path, 'customer-'.$customer->customer_code.'-'.$period.'.xlsx')->deleteFileAfterSend(true);
    }

    public function business(Request $request, WorkbookExportService $exports, AuditLogger $audit): BinaryFileResponse
    {
        abort_unless($request->user()->can('reports.export'), 403);
        $dates = $this->dates($request);
        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;
        $path = $exports->business($from, $to);
        $audit->log('business.complete_exported', metadata: ['format' => 'xlsx', 'from' => $from, 'to' => $to]);

        $period = $from || $to ? ($from ?: 'start').'-to-'.($to ?: 'today') : 'all-time';

        return response()->download($path, 'business-'.$period.'-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend(true);
    }

    /** @return array{from?: string, to?: string} */
    private function dates(Request $request): array
    {
        $dates = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        if (! empty($dates['from']) && ! empty($dates['to']) && $dates['from'] > $dates['to']) {
            throw ValidationException::withMessages(['from' => 'From date must not be after to date.']);
        }

        return $dates;
    }
}
