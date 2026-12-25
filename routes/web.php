<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\masterCustomerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RakController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\GudangProductController;
use App\Http\Controllers\InBoundController;
use App\Http\Controllers\OutBoundController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesFinanceController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseTaskController;
use App\Http\Controllers\WebCustomizationController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\SupplierPOController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\SubCategoryController;
use App\Http\Controllers\VariantController;
use App\Http\Controllers\ReturController;
use App\Http\Controllers\InternalInvoiceController;
use App\Http\Controllers\RekeningBankController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BundlePromoController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockCardController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'permission:dashboard'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/api/search/customers', [DashboardController::class, 'searchCustomers'])->name('api.search.customers');
    Route::get('/api/search/products', [DashboardController::class, 'searchProducts'])->name('api.search.products');

    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');

    Route::get('/users/create', [UserController::class, 'create'])
        ->middleware('permission:users.create')
        ->name('users.create');

    Route::post('/users', [UserController::class, 'store'])
        ->middleware('permission:users.create')
        ->name('users.store');

    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.edit')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->name('users.update');
    Route::get('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.edit')->name('users.reset-password');
    Route::put('/users/{user}/reset-password', [UserController::class, 'updatePassword'])->middleware('permission:users.edit')->name('users.update-password');

    Route::delete('/users/{user}', [UserController::class, 'destroy'])
        ->middleware('permission:users.delete')
        ->name('users.destroy');

    Route::prefix('roles')->name('roles.')->middleware('permission:roles.manage')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/create', [RoleController::class, 'create'])->name('create');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
        Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->middleware('permission:suppliers.view')->name('index');
        Route::get('/vendors', [SupplierController::class, 'index'])->middleware('permission:suppliers.view')->name('vendors');

        Route::get('/contacts', [SupplierController::class, 'contacts'])->middleware('permission:suppliers.view')->name('contacts');
        Route::get('/contacts/create', [SupplierController::class, 'createContact'])->middleware('permission:suppliers.create')->name('contacts.create');
        Route::post('/contacts', [SupplierController::class, 'storeContact'])->middleware('permission:suppliers.create')->name('contacts.store');
        Route::get('/contacts/{contact}/edit', [SupplierController::class, 'editContact'])->middleware('permission:suppliers.edit')->name('contacts.edit');
        Route::put('/contacts/{contact}', [SupplierController::class, 'updateContact'])->middleware('permission:suppliers.edit')->name('contacts.update');
        Route::delete('/contacts/{contact}', [SupplierController::class, 'destroyContact'])->middleware('permission:suppliers.delete')->name('contacts.destroy');

        Route::get('/products', [SupplierController::class, 'products'])->middleware('permission:suppliers.view')->name('products');
        Route::get('/products/create', [SupplierController::class, 'createProduct'])->middleware('permission:suppliers.create')->name('products.create');
        Route::post('/products', [SupplierController::class, 'storeProduct'])->middleware('permission:suppliers.create')->name('products.store');
        Route::get('/products/{product}/edit', [SupplierController::class, 'editProduct'])->middleware('permission:suppliers.edit')->name('products.edit');
        Route::put('/products/{product}', [SupplierController::class, 'updateProduct'])->middleware('permission:suppliers.edit')->name('products.update');
        Route::delete('/products/{product}', [SupplierController::class, 'destroyProduct'])->middleware('permission:suppliers.delete')->name('products.destroy');

        Route::get('/purchases', [SupplierController::class, 'purchases'])->middleware('permission:suppliers.view')->name('purchases');
        Route::get('/purchases/create', [SupplierController::class, 'createPurchase'])->middleware('permission:suppliers.create')->name('purchases.create');
        Route::post('/purchases', [SupplierController::class, 'storePurchase'])->middleware('permission:suppliers.create')->name('purchases.store');
        Route::get('/purchases/{purchaseHistory}/edit', [SupplierController::class, 'editPurchase'])->middleware('permission:suppliers.edit')->name('purchases.edit');
        Route::put('/purchases/{purchaseHistory}', [SupplierController::class, 'updatePurchase'])->middleware('permission:suppliers.edit')->name('purchases.update');
        Route::delete('/purchases/{purchaseHistory}', [SupplierController::class, 'destroyPurchase'])->middleware('permission:suppliers.delete')->name('purchases.destroy');

        Route::get('/payment-terms', [SupplierController::class, 'paymentTerms'])->middleware('permission:suppliers.view')->name('payment-terms');
        Route::get('/payment-terms/create', [SupplierController::class, 'createPaymentTerm'])->middleware('permission:suppliers.create')->name('payment-terms.create');
        Route::post('/payment-terms', [SupplierController::class, 'storePaymentTerm'])->middleware('permission:suppliers.create')->name('payment-terms.store');
        Route::get('/payment-terms/{paymentTerm}/edit', [SupplierController::class, 'editPaymentTerm'])->middleware('permission:suppliers.edit')->name('payment-terms.edit');
        Route::put('/payment-terms/{paymentTerm}', [SupplierController::class, 'updatePaymentTerm'])->middleware('permission:suppliers.edit')->name('payment-terms.update');
        Route::delete('/payment-terms/{paymentTerm}', [SupplierController::class, 'destroyPaymentTerm'])->middleware('permission:suppliers.delete')->name('payment-terms.destroy');

        Route::get('/create', [SupplierController::class, 'create'])->middleware('permission:suppliers.create')->name('create');
        Route::post('/', [SupplierController::class, 'store'])->middleware('permission:suppliers.create')->name('store');
        Route::get('/{supplier}', [SupplierController::class, 'show'])->middleware('permission:suppliers.view')->name('show');
        Route::get('/{supplier}/edit', [SupplierController::class, 'edit'])->middleware('permission:suppliers.edit')->name('edit');
        Route::put('/{supplier}', [SupplierController::class, 'update'])->middleware('permission:suppliers.edit')->name('update');
        Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->middleware('permission:suppliers.delete')->name('destroy');
    });

    Route::prefix('sales-finance')->name('sales-finance.')->group(function () {
        Route::get('/pre-orders', [SalesFinanceController::class, 'preOrders'])->middleware('permission:sales_finance.view')->name('pre-orders.index');
        Route::get('/invoices/js', [SalesFinanceController::class, 'invoicesJs'])->middleware('permission:sales_finance.view')->name('invoices.js');
        Route::get('/invoices/sjb', [SalesFinanceController::class, 'invoicesSjb'])->middleware('permission:sales_finance.view')->name('invoices.sjb');
        Route::get('/invoices/nearby', [SalesFinanceController::class, 'invoicesNearby'])->middleware('permission:sales_finance.view')->name('invoices.nearby');
        Route::get('/drafts/print-batch', [SalesFinanceController::class, 'printDraftBatch'])->middleware('permission:sales_finance.view')->name('draft.print-batch');
        Route::get('/', [SalesFinanceController::class, 'index'])->middleware('permission:sales_finance.view')->name('index');
        Route::get('/create', [SalesFinanceController::class, 'create'])->middleware('permission:sales_finance.create')->name('create');
        Route::post('/', [SalesFinanceController::class, 'store'])->middleware('permission:sales_finance.create')->name('store');
        Route::get('/{salesOrder}', [SalesFinanceController::class, 'show'])->middleware('permission:sales_finance.view')->name('show');
        Route::get('/{salesOrder}/edit', [SalesFinanceController::class, 'edit'])->middleware('permission:sales_finance.edit')->name('edit');
        Route::put('/{salesOrder}', [SalesFinanceController::class, 'update'])->middleware('permission:sales_finance.edit')->name('update');
        Route::delete('/{salesOrder}', [SalesFinanceController::class, 'destroy'])->middleware('permission:sales_finance.delete')->name('destroy');
        Route::post('/{salesOrder}/stock-check', [SalesFinanceController::class, 'checkStock'])->middleware('permission:sales_finance.edit')->name('stock-check');
        Route::post('/{salesOrder}/stock-approve', [SalesFinanceController::class, 'approveStock'])->middleware('permission:sales_finance.edit')->name('stock-approve');
        Route::post('/{salesOrder}/transfer-transaction', [SalesFinanceController::class, 'transferTransaction'])->middleware('permission:sales_finance.edit')->name('transfer-transaction');
        Route::post('/invoices/transfer-merge-js-to-sjb', [SalesFinanceController::class, 'transferMergeJsToSjb'])->middleware('permission:sales_finance.edit')->name('invoices.transfer-merge-js-to-sjb');
        Route::post('/invoices/merge-nearby', [SalesFinanceController::class, 'mergeNearbyInvoices'])->middleware('permission:sales_finance.edit')->name('invoices.merge-nearby');
        Route::post('/invoices/{invoice}/faktur-pajak', [SalesFinanceController::class, 'updateFakturPajak'])->middleware('permission:sales_finance.edit')->name('invoices.update-faktur');
        Route::post('/{salesOrder}/invoice', [SalesFinanceController::class, 'generateInvoice'])->middleware('permission:sales_finance.create')->name('invoice.generate');
        Route::post('/{salesOrder}/proforma-invoice', [SalesFinanceController::class, 'generateProformaInvoice'])->middleware('permission:sales_finance.create')->name('proforma.generate');
        Route::get('/{salesOrder}/proforma-invoice/print', [SalesFinanceController::class, 'printProformaInvoice'])->middleware('permission:sales_finance.view')->name('proforma.print');
        Route::get('/{salesOrder}/print-draft', [SalesFinanceController::class, 'printDraft'])->middleware('permission:sales_finance.view')->name('draft.print');
        Route::match(['get', 'post'], '/invoices/{invoice}/pdf', [SalesFinanceController::class, 'invoicePdf'])
            ->middleware('permission:sales_finance.view')
            ->name('invoices.pdf');
        Route::post('/invoice/consolidate', [SalesFinanceController::class, 'consolidateInvoices'])->middleware('permission:sales_finance.create')->name('invoice.consolidate');
        Route::post('/{salesOrder}/dp-payment', [SalesFinanceController::class, 'recordDpPayment'])->middleware('permission:sales_finance.create')->name('dp-payment.store');
        Route::get('/delivery-notes/{deliveryNote}/print', [SalesFinanceController::class, 'printDeliveryNote'])
            ->middleware('permission:sales_finance.view')
            ->name('delivery-notes.print');
        Route::post('/delivery-notes/{deliveryNote}/returns', [SalesFinanceController::class, 'storeReturn'])
            ->middleware('permission:sales_finance.edit')
            ->name('delivery-notes.returns.store');
    });

    Route::post('/sales-finance/merge', [SalesFinanceController::class, 'mergeInvoices'])->name('sales-finance.merge');

    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/ar', [FinanceController::class, 'ar'])->name('ar');
        Route::get('/ar/print', [FinanceController::class, 'printAr'])->name('ar.print');
        Route::put('/ar/{invoice}', [FinanceController::class, 'updatePiutang'])->name('ar.update');
        Route::put('/ar/{invoice}/payments/{payment}', [FinanceController::class, 'updatePiutangPayment'])->name('ar.payments.update');
        Route::delete('/ar/{invoice}/payments/{payment}', [FinanceController::class, 'destroyPiutangPayment'])->name('ar.payments.destroy');
        Route::get('/receivables', [FinanceController::class, 'receivables'])->name('receivables');
        Route::get('/receivables/{invoice}', [FinanceController::class, 'showPiutang'])->name('showPiutang');
        Route::get('/invoices/{invoice}', [FinanceController::class, 'showPiutang'])->name('show');
        Route::get('/invoices/{invoice}/print', [FinanceController::class, 'printInvoice'])->name('invoices.print');
        Route::get('/invoices/{invoice}/receipt', [FinanceController::class, 'printReceipt'])->name('invoices.receipt');
        Route::get('/ar-batch-receipt/{batchCode}', [FinanceController::class, 'printArBatchReceipt'])->name('ar.batch-receipt');
        Route::get('/payments/{payment}/receipt', [FinanceController::class, 'printPaymentReceipt'])->name('payments.receipt');
        Route::patch('/payments/{payment}/toggle-check', [FinanceController::class, 'togglePaymentCheck'])->name('payments.toggle-check');
        Route::get('/receivables/{invoice}/payment', [FinanceController::class, 'paymentForm'])->name('payment.form');
        Route::get('/ap', [FinanceController::class, 'ap'])->name('ap');
        Route::get('/ap/{supplierPo}', [FinanceController::class, 'showHutang'])->name('ap.show');
        Route::put('/ap/{supplierPo}', [FinanceController::class, 'updateHutang'])->name('ap.update');
        Route::put('/ap/{supplierPo}/payments/{payment}', [FinanceController::class, 'updateHutangPayment'])->name('ap.payments.update');
        Route::delete('/ap/{supplierPo}/payments/{payment}', [FinanceController::class, 'destroyHutangPayment'])->name('ap.payments.destroy');
        Route::get('/ap/{supplierPo}/receipt', [FinanceController::class, 'printApReceipt'])->name('ap.receipt');
        Route::get('/ap-batch-receipt/{batchCode}', [FinanceController::class, 'printApBatchReceipt'])->name('ap.batch-receipt');
        Route::post('/ap-payment-batch', [FinanceController::class, 'storeApBatchPayment'])->name('ap.payment.batch');
        Route::post('/payment-batch', [FinanceController::class, 'storeBatchPayment'])->name('payment.batch');
        Route::post('/payment/{invoice?}', [FinanceController::class, 'storePayment'])->name('payment.store');
        Route::post('/invoices/{invoice}/faktur-pajak', [FinanceController::class, 'updateFakturPajak'])->name('invoices.update-faktur');
        Route::post('/invoices/{invoice}/send-email', [FinanceController::class, 'sendInvoiceEmail'])->name('invoices.send-email');
        Route::get('/report', [FinanceController::class, 'report'])->name('report');
        Route::get('/report/print', [FinanceController::class, 'printReport'])->name('report.print');
    });

    Route::get('/supplier-po/api/unlinked-inbounds', [SupplierPOController::class, 'apiUnlinkedInbounds'])->name('supplier-po.api.unlinked-inbounds');
    Route::post('/supplier-po/create-from-shortage', [SupplierPOController::class, 'createFromShortage'])->name('supplier-po.create-from-shortage');
    Route::post('/supplier-po/bulk-delete', [SupplierPOController::class, 'bulkDestroy'])->name('supplier-po.bulk-delete');
    Route::resource('/supplier-po', SupplierPOController::class);
    Route::get('/supplier-po/{supplierPo}/invoice', [SupplierPOController::class, 'invoice'])
        ->name('supplier-po.invoice');

    Route::get('/bundle-promos/api/active', [BundlePromoController::class, 'apiActiveList'])->name('bundle-promos.api.active');
    Route::resource('/bundle-promos', BundlePromoController::class);

    Route::post('/invoices/{invoice}/delivery-note', [SalesFinanceController::class, 'storeDeliveryNote'])
        ->middleware('permission:sales_finance.edit')
        ->name('invoices.delivery-note.store');

    Route::post('/invoices/{invoice}/payments', [SalesFinanceController::class, 'storePayment'])
        ->middleware('permission:sales_finance.create')
        ->name('invoices.payments.store');

    Route::patch('/invoices/{invoice}/check-faktur', [SalesFinanceController::class, 'checkFaktur'])
        ->middleware('permission:sales_finance.edit')
        ->name('invoices.check-faktur');

    Route::post('/invoices/{invoice}/send-email', [FinanceController::class, 'sendInvoiceEmail'])
        ->name('invoices.send-email.global');

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->middleware('permission:activity_logs.view')
        ->name('activity-logs.index');

    Route::get('/sessions', [SessionController::class, 'index'])
        ->middleware('permission:sessions.manage')
        ->name('sessions.index');

    Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])
        ->middleware('permission:sessions.manage')
        ->name('sessions.destroy');

    Route::get('/web-customization', [WebCustomizationController::class, 'edit'])
        ->middleware('permission:roles.manage')
        ->name('web-customization.edit');

    Route::put('/web-customization', [WebCustomizationController::class, 'update'])
        ->middleware('permission:roles.manage')
        ->name('web-customization.update');

    Route::post('/option-types', [WebCustomizationController::class, 'saveOptionType'])
        ->name('option-types.save');

    // Product Management Routes
    Route::get('/products/download-template', [App\Http\Controllers\ProductController::class, 'downloadTemplate'])->name('products.download-template');
    Route::post('/products/import', [App\Http\Controllers\ProductController::class, 'import'])->name('products.import');
    Route::get('/products/export', [App\Http\Controllers\ProductController::class, 'export'])->name('products.export');
    Route::post('/products/sync', [App\Http\Controllers\ProductController::class, 'sync'])->name('products.sync');
    Route::patch('/products/{product}/price', [App\Http\Controllers\ProductController::class, 'updatePrice'])->name('products.update-price');
    Route::resource('/products', App\Http\Controllers\ProductController::class);

    Route::prefix('master-customer')->name('master-customer.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_SALES)->group(function () {
        Route::get('/', [masterCustomerController::class, 'index'])->name('index');
        Route::get('/create', [masterCustomerController::class, 'create'])->name('create');
        Route::post('/', [masterCustomerController::class, 'store'])->name('store');
        Route::get('/{customer}/edit', [masterCustomerController::class, 'edit'])->name('edit');
        Route::put('/{customer}', [masterCustomerController::class, 'update'])->name('update');
        Route::delete('/{customer}', [masterCustomerController::class, 'destroy'])->name('destroy');
        Route::get('/import', [masterCustomerController::class, 'importPage'])->name('importPage');
        Route::post('/import', [masterCustomerController::class, 'import'])->name('import');
        Route::get('/export', [masterCustomerController::class, 'export'])->name('export');
        Route::get('/tamplate', [masterCustomerController::class, 'tamplate'])->name('tamplate');
    });
    Route::prefix('rak')->name('rak.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG)->group(function () {
        Route::get('/', [RakController::class, 'index'])->name('index');
        Route::get('/create', [RakController::class, 'create'])->name('create');
        Route::post('/', [RakController::class, 'store'])->name('store');
        Route::get('/{rak}/edit', [RakController::class, 'edit'])->name('edit');
        Route::put('/{rak}', [RakController::class, 'update'])->name('update');
        Route::delete('/{rak}', [RakController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('inbound')->name('inbound.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG)->group(function () {
        Route::get('/', [InBoundController::class, 'index'])->name('index');
        Route::get('/create', [InBoundController::class, 'create'])->name('create');
        Route::post('/', [InBoundController::class, 'store'])->name('store');
        Route::get('/{inbound}/edit', [InBoundController::class, 'edit'])->name('edit');
        Route::put('/{inbound}', [InBoundController::class, 'update'])->name('update');
        Route::patch('/{inbound}/cancel', [InBoundController::class, 'cancel'])->name('cancel');
        Route::patch('/{inbound}/toggle-check', [InBoundController::class, 'toggleCheck'])->name('toggle-check');
        Route::get('/{inbound}/print', [InBoundController::class, 'printInbound'])->name('print');
        Route::delete('/{inbound}', [InBoundController::class, 'destroy'])->name('destroy');
        Route::match(['delete', 'post'], '/{inbound}/delete', [InBoundController::class, 'destroy'])->name('destroy.alt');
        Route::get('/{inbound}/download-pdf', [InBoundController::class, 'downloadPdf'])
        ->name('pdf');
        Route::post('/sync', [InBoundController::class, 'sync'])->name('sync');
    });
    Route::prefix('gudang-product')->name('gudang-product.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG)->group(function () {
        Route::get('/export', [GudangProductController::class, 'export'])->name('export');
        Route::get('/download-template', [GudangProductController::class, 'downloadTemplate'])->name('download-template');
        Route::get('/product-options', [GudangProductController::class, 'productOptions'])->name('productOptions');
        Route::post('/import', [GudangProductController::class, 'import'])->name('import');
        Route::get('/import', [GudangProductController::class, 'importPage'])->name('importPage');

        Route::get('/', [GudangProductController::class, 'index'])->name('index');
        Route::get('/create', [GudangProductController::class, 'create'])->name('create');
        Route::post('/', [GudangProductController::class, 'store'])->name('store');
        Route::post('/store-manual', [GudangProductController::class, 'storeManual'])->name('storeManual');
        Route::get('/{gudangProduct}/edit', [GudangProductController::class, 'edit'])->name('edit');
        Route::put('/{gudangProduct}', [GudangProductController::class, 'update'])->name('update');
        Route::post('/split-rack', [GudangProductController::class, 'splitRack'])->name('splitRack');
        Route::delete('/{gudangProduct}', [GudangProductController::class, 'destroy'])->name('destroy');
        Route::post('/sync', [GudangProductController::class, 'sync'])->name('sync');
    });
    Route::prefix('warehouse-task')->name('warehouse-task.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG . ',' . User::ROLE_SALES)->group(function () {
        Route::get('/', [WarehouseTaskController::class, 'index'])->name('index');
        Route::get('/create', [WarehouseTaskController::class, 'create'])->name('create');
        Route::post('/', [WarehouseTaskController::class, 'store'])->name('store');
        Route::get('/{warehouseTask}/edit', [WarehouseTaskController::class, 'edit'])->name('edit');
        Route::put('/{warehouseTask}', [WarehouseTaskController::class, 'update'])->name('update');
        Route::delete('/{warehouseTask}', [WarehouseTaskController::class, 'destroy'])->name('destroy');
        Route::patch('/{warehouseTask}/process', [WarehouseTaskController::class, 'process'])->name('process');
        Route::patch('/{warehouseTask}/complete', [WarehouseTaskController::class, 'complete'])->name('complete');
        Route::patch('/{warehouseTask}/toggle-check', [WarehouseTaskController::class, 'toggleAdminCheck'])->name('toggle-check');
        Route::get('/{warehouseTask}/print', [WarehouseTaskController::class, 'print'])->name('print');
    });
    Route::prefix('outbound')->name('outbound.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG)->group(function () {
        Route::get('/', [OutBoundController::class, 'index'])->name('index');
        Route::get('/create/{warehouseTask}', [OutBoundController::class, 'create'])->name('create');
        Route::post('/', [OutBoundController::class, 'store'])->name('store');
        Route::put('/{outBound}', [OutBoundController::class, 'update'])->name('update');
        Route::get('/{outBound}/print', [OutBoundController::class, 'print'])->name('print');
        Route::delete('/{outBound}', [OutBoundController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('kartu-stok')->name('stock-cards.')->middleware('role:' . User::ROLE_SUPER_ADMIN . ',' . User::ROLE_GUDANG)->group(function () {
        Route::get('/', [StockCardController::class, 'index'])->name('index');
        Route::get('/products-by-rack', [StockCardController::class, 'productsByRack'])->name('products-by-rack');
        Route::get('/print', [StockCardController::class, 'print'])->name('print');
        Route::get('/export-excel', [StockCardController::class, 'exportExcel'])->name('export-excel');
        Route::post('/recalculate', [StockCardController::class, 'recalculate'])->name('recalculate');
        Route::delete('/mutations/{mutation}', [StockCardController::class, 'destroyMutation'])->name('mutations.destroy');
    });

    Route::prefix('adjust-stok')->name('stock-adjustments.')->middleware('role:' . User::ROLE_SUPER_ADMIN)->group(function () {
        Route::get('/', [StockAdjustmentController::class, 'index'])->name('index');
        Route::get('/product-racks', [StockAdjustmentController::class, 'racksByProduct'])->name('product-racks');
        Route::post('/', [StockAdjustmentController::class, 'store'])->name('store');
    });

    Route::resource('/brands', BrandController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('/categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('/sub-categories', SubCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('/variants', VariantController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('/returs/api/sales-order/{salesOrder}/items', [ReturController::class, 'apiSalesOrderItems'])->name('returs.api.sales-order-items');
    Route::get('/returs/api/supplier-po/{supplierPo}/items', [ReturController::class, 'apiSupplierPoItems'])->name('returs.api.supplier-po-items');
    Route::get('/returs/create', [ReturController::class, 'create'])->name('returs.create');
    Route::get('/returs/{retur}/pdf', [ReturController::class, 'pdf'])->name('returs.pdf');
    Route::patch('/returs/{retur}/receive', [ReturController::class, 'receive'])->name('returs.receive');
    Route::patch('/returs/{retur}/cancel', [ReturController::class, 'cancel'])->name('returs.cancel');
    Route::resource('/returs', ReturController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('/internal-invoices', InternalInvoiceController::class)->only(['index', 'create', 'store', 'destroy']);
    Route::resource('/rekening-banks', RekeningBankController::class)->except(['show']);
});

Route::post('/api/external-orders', [\App\Http\Controllers\ExternalOrderController::class, 'store']);

