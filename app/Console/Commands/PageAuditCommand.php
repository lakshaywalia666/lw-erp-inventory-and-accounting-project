<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Reports\FinancialReportService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

class PageAuditCommand extends Command
{
    protected $signature = 'app:page-audit';

    protected $description = 'Render the major authenticated ERP pages and report HTTP failures without changing business data';

    public function handle(Kernel $kernel): int
    {
        $user = User::role('Owner')->oldest('id')->first() ?? User::query()->oldest('id')->first();
        if (! $user) {
            $this->error('No user exists for the authenticated page audit.');

            return self::FAILURE;
        }

        config(['session.driver' => 'array']);

        $customer = Customer::query()->first();
        $supplier = Supplier::query()->first();
        $product = Product::query()->first();
        $invoice = Invoice::query()->whereNotNull('invoice_number')->where('status', '!=', 'cancelled')->first()
            ?? Invoice::query()->where('status', '!=', 'cancelled')->first();
        $draftInvoice = Invoice::query()->where('status', 'draft')->first();
        $payment = Payment::query()->where('status', 'confirmed')->first();
        $purchase = Purchase::query()->whereNotNull('purchase_number')->first() ?? Purchase::query()->first();
        $draftPurchase = Purchase::query()->where('status', 'draft')->first();
        $journal = JournalEntry::query()->withoutDeletedPayments()->first();
        $audit = AuditLog::query()->first();
        $role = Role::query()->first();

        $pages = [
            'Dashboard' => route('dashboard'),
            'Global search' => route('global-search', ['q' => 'test']),
            'Customers' => route('customers.index'),
            'Customer create' => route('customers.create'),
            'Customer duplicates' => route('customers.duplicates'),
            'Customer lookup' => route('customers.lookup', ['phone' => '9800000001']),
            'Customer search' => route('customers.search', ['q' => 'Demo']),
            'Suppliers' => route('suppliers.index'),
            'Supplier create' => route('suppliers.create'),
            'Products' => route('products.index'),
            'Product create' => route('products.create'),
            'Catalog' => route('catalog.index'),
            'Inventory' => route('inventory.index'),
            'Low stock' => route('inventory.index', ['low_stock' => 1]),
            'Inventory movements' => route('inventory.movements'),
            'Inventory adjustment' => route('inventory.adjust.create'),
            'Inventory transfer' => route('inventory.transfer.create'),
            'Sales invoices' => route('invoices.index'),
            'Quotations' => route('quotations.index'),
            'Quotation create' => route('quotations.create'),
            'Invoice Recycle Bin' => route('invoices.recycle-bin'),
            'Invoice create' => route('invoices.create'),
            'Purchases' => route('purchases.index'),
            'Purchase create' => route('purchases.create'),
            'Expenses' => route('expenses.index'),
            'Expense create' => route('expenses.create'),
            'Payments' => route('payments.index'),
            'Payment Recycle Bin' => route('payments.recycle-bin'),
            'Customer receipt create' => route('payments.create'),
            'Supplier payment create' => route('payments.suppliers.create'),
            'Accounting' => route('accounting.index'),
            'Journal register' => route('accounting.journals.index'),
            'Manual voucher' => route('accounting.vouchers.create'),
            'Financial periods' => route('accounting.periods.index'),
            'Reports' => route('reports.index'),
            'Password settings' => route('password.edit'),
            'Security' => route('security.index'),
            'Two-factor setup' => route('security.mfa.setup'),
            'Staff' => route('admin.users.index'),
            'Staff create' => route('admin.users.create'),
            'Roles' => route('admin.roles.index'),
            'Role create' => route('admin.roles.create'),
            'Business settings' => route('admin.settings.edit'),
            'Audit log' => route('admin.audit.index'),
            'System health' => route('admin.health'),
            'Backups' => route('admin.backups.index'),
        ];

        if ($customer) {
            $pages['Customer ledger PDF'] = route('accounting.customers.ledger.download', [
                $customer, 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString(), 'format' => 'pdf',
            ]);
            $pages['Customer ledger Excel'] = route('accounting.customers.ledger.download', [
                $customer, 'from' => '1900-01-01', 'to' => now()->toDateString(), 'format' => 'xlsx',
            ]);
        }

        foreach (FinancialReportService::allowed() as $report => $label) {
            $pages['Report: '.$label] = route('reports.show', $report);
        }

        $this->addModelPages($pages, $customer, [
            'Customer profile' => 'customers.show', 'Customer edit' => 'customers.edit',
            'Customer purchase history' => 'customers.purchase-history', 'Customer ledger' => 'accounting.customers.ledger',
            'Customer complete export' => 'customers.complete-export',
        ]);
        $this->addModelPages($pages, $supplier, [
            'Supplier profile' => 'suppliers.show', 'Supplier edit' => 'suppliers.edit',
            'Supplier ledger' => 'accounting.suppliers.ledger',
        ]);
        $this->addModelPages($pages, $product, ['Product profile' => 'products.show', 'Product edit' => 'products.edit']);
        $this->addModelPages($pages, $invoice, ['Invoice profile' => 'invoices.show', 'Invoice PDF' => 'invoices.pdf']);
        $this->addModelPages($pages, $draftInvoice, ['Invoice edit' => 'invoices.edit']);
        $this->addModelPages($pages, $payment, ['Payment profile' => 'payments.show', 'Receipt PDF' => 'payments.pdf']);
        $this->addModelPages($pages, $purchase, ['Purchase profile' => 'purchases.show']);
        $this->addModelPages($pages, $draftPurchase, ['Purchase edit' => 'purchases.edit']);
        $this->addModelPages($pages, $journal, ['Journal profile' => 'accounting.journals.show']);
        $this->addModelPages($pages, $audit, ['Audit event' => 'admin.audit.show']);
        $this->addModelPages($pages, $user, ['Staff edit' => 'admin.users.edit']);
        $this->addModelPages($pages, $role, ['Role edit' => 'admin.roles.edit']);

        $failures = [];
        $bar = $this->output->createProgressBar(count($pages));
        $bar->start();
        foreach ($pages as $label => $url) {
            Auth::guard('web')->setUser($user);
            $request = Request::create($url, 'GET', server: [
                'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,application/json',
                'HTTP_USER_AGENT' => 'Business-ERP-Page-Audit/1.0',
            ]);
            $request->setUserResolver(fn () => $user);

            try {
                $response = $kernel->handle($request);
                $status = $response->getStatusCode();
                $location = (string) $response->headers->get('Location');
                if ($status >= 400 || ($status >= 300 && str_contains($location, '/login'))) {
                    $exception = $response->exception ?? null;
                    $details = $exception ? ': '.$exception::class.' — '.$exception->getMessage() : '';
                    $failures[] = "{$label}: HTTP {$status}{$details}".($location ? " -> {$location}" : '');
                }
                $kernel->terminate($request, $response);
            } catch (\Throwable $exception) {
                $failures[] = $label.': '.$exception::class.' — '.$exception->getMessage();
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);
        Auth::guard('web')->forgetUser();

        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->error($failure);
            }
            $this->error(count($failures).' page audit failure(s) found.');

            return self::FAILURE;
        }

        $this->info(count($pages).' authenticated pages and downloads rendered without HTTP errors.');

        return self::SUCCESS;
    }

    /** @param array<string,string> $pages @param array<string,string> $routes */
    private function addModelPages(array &$pages, mixed $model, array $routes): void
    {
        if (! $model) {
            return;
        }
        foreach ($routes as $label => $routeName) {
            $pages[$label] = route($routeName, $model);
        }
    }
}
