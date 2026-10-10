<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/two-factor-challenge', [MfaChallengeController::class, 'create'])->name('mfa.challenge');
    Route::post('/two-factor-challenge', [MfaChallengeController::class, 'store'])->name('mfa.verify');
    Route::delete('/two-factor-challenge', [MfaChallengeController::class, 'destroy'])->name('mfa.cancel');
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.store');
});

// Signed, read-only links let a customer open a posted invoice PDF without an ERP login.
Route::get('shared/invoices/{invoice}/pdf', [InvoiceController::class, 'sharedPdf'])
    ->middleware('signed')->name('invoices.shared-pdf');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('/global-search', GlobalSearchController::class)->name('global-search');

    Route::get('customers/duplicates', [CustomerController::class, 'duplicates'])->middleware('permission:customers.view')->name('customers.duplicates');
    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->middleware('permission:customers.view')->name('customers.lookup');
    Route::get('customers/search', [CustomerController::class, 'search'])->middleware('permission:customers.view')->name('customers.search');
    Route::get('customers/{customer}/purchase-history', [CustomerController::class, 'purchaseHistory'])->middleware('permission:customers.view')->name('customers.purchase-history');
    Route::get('customers/{customer}/complete-export', [DataExportController::class, 'customer'])->middleware('permission:customers.export')->name('customers.complete-export');
    Route::post('customers/{customer}/notes', [CustomerController::class, 'note'])->middleware('permission:customers.edit')->name('customers.notes.store');
    Route::post('customers/{customer}/merge', [CustomerController::class, 'merge'])->middleware('permission:customers.merge')->name('customers.merge');
    Route::resource('customers', CustomerController::class)->middleware('permission:customers.view');
    Route::resource('suppliers', SupplierController::class)->middleware('permission:suppliers.view');
    Route::get('products/barcode/lookup', [ProductController::class, 'barcode'])->middleware('permission:products.view')->name('products.barcode');
    Route::get('products/{product}/image', [ProductController::class, 'image'])->middleware('permission:products.view')->name('products.image');
    Route::resource('products', ProductController::class)->middleware('permission:products.view');
    Route::get('catalog', [CatalogController::class, 'index'])->middleware('permission:products.view')->name('catalog.index');
    Route::post('catalog/categories', [CatalogController::class, 'category'])->middleware('permission:products.create')->name('catalog.categories.store');
    Route::post('catalog/brands', [CatalogController::class, 'brand'])->middleware('permission:products.create')->name('catalog.brands.store');
    Route::post('catalog/units', [CatalogController::class, 'unit'])->middleware('permission:products.create')->name('catalog.units.store');
    Route::post('catalog/tax-rates', [CatalogController::class, 'taxRate'])->middleware('permission:settings.edit')->name('catalog.tax-rates.store');
    Route::post('catalog/locations', [CatalogController::class, 'location'])->middleware('permission:inventory.adjust')->name('catalog.locations.store');
    Route::get('inventory', [InventoryController::class, 'index'])->middleware('permission:inventory.view')->name('inventory.index');
    Route::get('inventory/movements', [InventoryController::class, 'movements'])->middleware('permission:inventory.view')->name('inventory.movements');
    Route::get('inventory/adjust', [InventoryController::class, 'adjustForm'])->middleware('permission:inventory.adjust')->name('inventory.adjust.create');
    Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.adjust')->name('inventory.adjust.store');
    Route::get('inventory/transfer', [InventoryController::class, 'transferForm'])->middleware('permission:inventory.transfer')->name('inventory.transfer.create');
    Route::post('inventory/transfer', [InventoryController::class, 'transfer'])->middleware('permission:inventory.transfer')->name('inventory.transfer.store');
    Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->middleware('permission:quotations.view')->name('quotations.pdf');
    Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->middleware('permission:quotations.convert')->name('quotations.convert');
    Route::post('quotations/{quotation}/cancel', [QuotationController::class, 'cancel'])->middleware('permission:quotations.cancel')->name('quotations.cancel');
    Route::resource('quotations', QuotationController::class)->except('destroy')->middleware('permission:quotations.view');
    Route::get('invoices/recycle-bin', [InvoiceController::class, 'recycleBin'])->middleware('permission:invoices.cancel')->name('invoices.recycle-bin');
    Route::post('invoices/recycle-bin/bulk', [InvoiceController::class, 'bulkRecycle'])->middleware('permission:invoices.cancel')->name('invoices.recycle-bin.bulk');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('permission:invoices.view')->name('invoices.pdf');
    Route::post('invoices/{invoice}/confirm', [InvoiceController::class, 'confirm'])->middleware('permission:invoices.confirm')->name('invoices.confirm');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:invoices.cancel')->name('invoices.cancel');
    Route::post('invoices/{invoice}/restore', [InvoiceController::class, 'restore'])->middleware('permission:invoices.cancel')->name('invoices.restore');
    Route::post('invoices/{invoice}/return', [InvoiceController::class, 'returnItems'])->middleware('permission:invoices.return')->name('invoices.return');
    Route::resource('invoices', InvoiceController::class)->except('destroy')->middleware('permission:invoices.view');
    Route::get('payments/recycle-bin', [PaymentController::class, 'recycleBin'])->middleware('permission:payments.cancel')->name('payments.recycle-bin');
    Route::post('payments/recycle-bin/bulk', [PaymentController::class, 'bulkRecycle'])->middleware('permission:payments.cancel')->name('payments.recycle-bin.bulk');
    Route::get('payments/{payment}/pdf', [PaymentController::class, 'pdf'])->middleware('permission:payments.view')->name('payments.pdf');
    Route::get('supplier-payments/create', [PaymentController::class, 'createSupplier'])->middleware('permission:payments.create')->name('payments.suppliers.create');
    Route::post('supplier-payments', [PaymentController::class, 'storeSupplier'])->middleware('permission:payments.create')->name('payments.suppliers.store');
    Route::post('payments/{payment}/cancel', [PaymentController::class, 'cancel'])->middleware('permission:payments.cancel')->name('payments.cancel');
    Route::post('payments/{payment}/restore', [PaymentController::class, 'restore'])->middleware('permission:payments.cancel')->name('payments.restore');
    Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'show'])->middleware('permission:payments.view');
    Route::post('purchases/{purchase}/confirm', [PurchaseController::class, 'confirm'])->middleware('permission:purchases.confirm')->name('purchases.confirm');
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->middleware('permission:purchases.cancel')->name('purchases.cancel');
    Route::post('purchases/{purchase}/return', [PurchaseController::class, 'returnItems'])->middleware('permission:purchases.return')->name('purchases.return');
    Route::resource('purchases', PurchaseController::class)->except('destroy')->middleware('permission:purchases.view');
    Route::get('expenses/attachments/{attachment}', [ExpenseController::class, 'attachment'])->middleware('permission:expenses.view')->name('expenses.attachments.download');
    Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->middleware('permission:expenses.cancel')->name('expenses.cancel');
    Route::resource('expenses', ExpenseController::class)->only(['index', 'create', 'store', 'show'])->middleware('permission:expenses.view');
    Route::get('accounting', [AccountingController::class, 'index'])->middleware('permission:accounting.view')->name('accounting.index');
    Route::post('accounting/accounts', [AccountingController::class, 'storeAccount'])->middleware('permission:accounting.settings')->name('accounting.accounts.store');
    Route::put('accounting/accounts/{account}', [AccountingController::class, 'updateAccount'])->middleware('permission:accounting.settings')->name('accounting.accounts.update');
    Route::post('accounting/banks', [AccountingController::class, 'storeBank'])->middleware('permission:accounting.settings')->name('accounting.banks.store');
    Route::get('accounting/journals', [AccountingController::class, 'journals'])->middleware('permission:accounting.view')->name('accounting.journals.index');
    Route::get('accounting/journals/{journal}', [AccountingController::class, 'showJournal'])->middleware('permission:accounting.view')->name('accounting.journals.show');
    Route::get('accounting/vouchers/create', [AccountingController::class, 'createVoucher'])->middleware('permission:accounting.vouchers')->name('accounting.vouchers.create');
    Route::post('accounting/vouchers', [AccountingController::class, 'storeVoucher'])->middleware('permission:accounting.vouchers')->name('accounting.vouchers.store');
    Route::get('accounting/periods', [AccountingController::class, 'periods'])->middleware('permission:accounting.periods')->name('accounting.periods.index');
    Route::post('accounting/financial-years', [AccountingController::class, 'storeYear'])->middleware('permission:accounting.periods')->name('accounting.years.store');
    Route::post('accounting/period-locks', [AccountingController::class, 'lockPeriod'])->middleware('permission:accounting.periods')->name('accounting.periods.lock');
    Route::post('accounting/period-locks/{periodLock}/reopen', [AccountingController::class, 'reopenPeriod'])->middleware('permission:accounting.reopen')->name('accounting.periods.reopen');
    Route::get('accounting/customers/{customer}/ledger', [AccountingController::class, 'customerLedger'])->middleware('permission:accounting.view')->name('accounting.customers.ledger');
    Route::get('accounting/customers/{customer}/ledger/download', [AccountingController::class, 'downloadCustomerLedger'])->middleware('permission:accounting.view')->name('accounting.customers.ledger.download');
    Route::get('accounting/suppliers/{supplier}/ledger', [AccountingController::class, 'supplierLedger'])->middleware('permission:accounting.view')->name('accounting.suppliers.ledger');
    Route::get('reports', [ReportController::class, 'index'])->middleware('permission:reports.view')->name('reports.index');
    Route::get('reports/{report}', [ReportController::class, 'show'])->middleware('permission:reports.view')->name('reports.show');
    Route::get('business-complete-export', [DataExportController::class, 'business'])->middleware('permission:reports.export')->name('business.complete-export');

    Route::get('/profile/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/profile/password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('/confirm-password', [PasswordController::class, 'confirmForm'])->name('password.confirm');
    Route::post('/confirm-password', [PasswordController::class, 'confirm'])->name('password.confirm.store');

    Route::prefix('security')->name('security.')->group(function (): void {
        Route::get('/', [SecurityController::class, 'index'])->name('index');
        Route::get('/two-factor', [SecurityController::class, 'mfaSetup'])->name('mfa.setup');
        Route::post('/two-factor', [SecurityController::class, 'mfaConfirm'])->name('mfa.confirm');
        Route::delete('/two-factor', [SecurityController::class, 'mfaDisable'])->name('mfa.disable');
        Route::get('/recovery-codes', [SecurityController::class, 'recoveryCodes'])->name('recovery-codes');
        Route::put('/transaction-pin', [SecurityController::class, 'updatePin'])->name('pin.update');
        Route::delete('/sessions/{session}', [SecurityController::class, 'revokeSession'])->name('sessions.destroy');
        Route::delete('/account', [SecurityController::class, 'destroyAccount'])->name('account.destroy');
    });

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::resource('users', UserController::class)->except('show')->middleware('permission:users.view');
        Route::delete('users/{user}/sessions', [UserController::class, 'revokeSessions'])->middleware('permission:users.sessions')->name('users.sessions.destroy');
        Route::resource('roles', RoleController::class)->except('show')->middleware('permission:roles.view');
        Route::get('settings', [BusinessSettingsController::class, 'edit'])->middleware('permission:settings.view')->name('settings.edit');
        Route::put('settings', [BusinessSettingsController::class, 'update'])->middleware('permission:settings.edit')->name('settings.update');
        Route::get('audit', [AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit.index');
        Route::get('audit/{auditLog}', [AuditLogController::class, 'show'])->middleware('permission:audit.view')->name('audit.show');
        Route::get('health', HealthController::class)->middleware('permission:health.view')->name('health');
        Route::get('backups', [BackupController::class, 'index'])->middleware('permission:backup.view')->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->middleware('permission:backup.create')->name('backups.store');
        Route::post('backups/{backup}/download', [BackupController::class, 'download'])->middleware('permission:backup.download')->name('backups.download');
        Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])->middleware('permission:backup.restore')->name('backups.restore');
        Route::delete('backups/{backup}', [BackupController::class, 'destroy'])->middleware('permission:backup.delete')->name('backups.destroy');
    });
});

// Enabled only for an isolated portfolio deployment with fictional data.
Route::get('/demo', function () {
    abort_unless(getenv('PORTFOLIO_DEMO') === '1', 404);
    $user = \App\Models\User::where('username', 'demo')->firstOrFail();
    \Illuminate\Support\Facades\Auth::login($user);
    request()->session()->regenerate();
    return redirect('/dashboard');
});
