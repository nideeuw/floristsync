<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CancellationRequestController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\OrderCancellationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderMilestoneController;
use App\Http\Controllers\Admin\OrderShippingController;
use App\Http\Controllers\Admin\PaymentIssueController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImportController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RestockController;
use App\Http\Controllers\Admin\SalesCsvExportController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StockAdjustmentController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\StockHistoryController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Cashier\CancelTransactionController;
use App\Http\Controllers\Cashier\LoginController as CashierLoginController;
use App\Http\Controllers\Cashier\PosController;
use App\Http\Controllers\Cashier\TransactionController;
use App\Http\Controllers\Customer\CancelOrderController;
use App\Http\Controllers\Customer\CartController;
use App\Http\Controllers\Customer\CatalogController;
use App\Http\Controllers\Customer\CheckoutController;
use App\Http\Controllers\Customer\HomeController;
use App\Http\Controllers\Customer\TrackController;
use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\ProfileController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

// =====================================================================
// CUSTOMER AREA: login at /login (Breeze)
// =====================================================================
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
Route::get('/products/{product}', [CatalogController::class, 'show'])->name('products.show');

Route::get('/cart', [CartController::class, 'index'])->name('cart');
Route::post('/cart/{product}', [CartController::class, 'add'])->name('cart.add');
Route::patch('/cart/{product}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/{product}', [CartController::class, 'remove'])->name('cart.remove');

Route::get('/dashboard', DashboardRedirectController::class)->middleware('auth')->name('dashboard');

// Members only
Route::middleware(['auth', 'role:'.Role::MEMBER])->group(function () {

    Route::middleware('menu.perm:checkout')->group(function () {
        Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
        Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
    });

    Route::get('/track', [TrackController::class, 'index'])
        ->middleware('menu.perm:track')->name('track');

    Route::get('/track/{transaction}/invoice', [TrackController::class, 'invoice'])
        ->middleware('menu.perm:track')->name('track.invoice');

    Route::post('/track/{transaction}/invoice/resend', [TrackController::class, 'resendInvoice'])
        ->middleware('menu.perm:track,edit')->name('track.invoice.resend');

    Route::post('/track/{transaction}/received', [TrackController::class, 'received'])
        ->middleware('menu.perm:track,edit')->name('track.received');

    Route::get('/track/{transaction}/pay', [TrackController::class, 'pay'])
        ->middleware('menu.perm:track')->name('track.pay');

    Route::post('/track/{transaction}/pay', [TrackController::class, 'resume'])
        ->middleware('menu.perm:track,edit')->name('track.pay.resume');

    Route::post('/track/{transaction}/cancel', [CancelOrderController::class, 'store'])
        ->middleware('menu.perm:track,edit')->name('track.cancel');

    Route::middleware('menu.perm:notifications')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->whereNumber('notification')->name('notifications.read');
    });

    // Breeze profile (customer account)
    Route::middleware('menu.perm:profile.edit')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    Route::middleware('menu.perm:profile.edit,edit')->group(function () {
        Route::get('/profile/email', [EmailChangeController::class, 'show'])->name('profile.email.verify');
        Route::post('/profile/email', [EmailChangeController::class, 'store'])
            ->middleware('throttle:10,1')->name('profile.email.verify.store');
        Route::post('/profile/email/resend', [EmailChangeController::class, 'resend'])
            ->middleware('throttle:6,1')->name('profile.email.resend');
        Route::post('/profile/email/cancel', [EmailChangeController::class, 'cancel'])->name('profile.email.cancel');
    });
});

// =====================================================================
// ADMIN AREA: login at /admin/login (admin order, admin inventory, owner)
// =====================================================================
Route::prefix('admin')->name('admin.')->group(function () {

    // Login door
    Route::get('login', [AdminLoginController::class, 'create'])->name('login');
    Route::post('login', [AdminLoginController::class, 'store'])->name('login.store');
    Route::post('logout', [AdminLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'role:'.implode(',', Role::ADMIN_PANEL_ROLES)])->group(function () {

        Route::get('/', [DashboardController::class, 'index'])
            ->middleware('menu.perm:admin.dashboard')
            ->name('dashboard');

        // ---- Notifications ----
        Route::middleware('menu.perm:admin.notifications')->group(function () {
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
            Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
                ->whereNumber('notification')->name('notifications.read');
        });

        // ---- Order management ----
        Route::middleware('menu.perm:admin.orders')->group(function () {
            Route::get('orders', [OrderController::class, 'index'])->name('orders');
            Route::get('orders/{transaction}', [OrderController::class, 'show'])->name('orders.show');
            Route::patch('orders/{transaction}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
            Route::patch('orders/{transaction}/tracking-number', [OrderController::class, 'updateTrackingNumber'])->name('orders.tracking');
        });

        Route::get('order-milestones', [OrderMilestoneController::class, 'index'])
            ->middleware('menu.perm:admin.orders.milestone')->name('orders.milestone');

        Route::get('order-shipping', [OrderShippingController::class, 'index'])
            ->middleware('menu.perm:admin.orders.shipping')->name('orders.shipping');

        Route::get('order-cancellations', [OrderCancellationController::class, 'index'])
            ->middleware('menu.perm:admin.orders.cancellations')->name('orders.cancellations');
        Route::patch('order-cancellations/{transaction}/approve', [OrderCancellationController::class, 'approve'])
            ->middleware('menu.perm:admin.orders.cancellations,approve')->name('orders.cancellations.approve');
        Route::patch('order-cancellations/{transaction}/reject', [OrderCancellationController::class, 'reject'])
            ->middleware('menu.perm:admin.orders.cancellations,approve')->name('orders.cancellations.reject');
        Route::patch('order-cancellations/{transaction}/cancel', [OrderCancellationController::class, 'cancel'])
            ->middleware('menu.perm:admin.orders.cancellations,approve')->name('orders.cancellations.cancel');
        Route::patch('order-cancellations/{transaction}/retry-refund', [OrderCancellationController::class, 'retryRefund'])
            ->middleware('menu.perm:admin.orders.cancellations,approve')->name('orders.cancellations.retry-refund');

        Route::get('payment-issues', [PaymentIssueController::class, 'index'])
            ->middleware('menu.perm:admin.orders.payment-issues')->name('orders.payment-issues');
        Route::post('payment-issues/{transaction}/recheck', [PaymentIssueController::class, 'recheck'])
            ->middleware('menu.perm:admin.orders.payment-issues,edit')->name('orders.payment-issues.recheck');

        // ---- Inventory ----
        Route::middleware('menu.perm:admin.products.index')->group(function () {
            Route::get('products/import', [ProductImportController::class, 'create'])->name('products.import');
            Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
            Route::post('products/import', [ProductImportController::class, 'store'])
                ->middleware('throttle:10,1')->name('products.import.store');
            Route::get('products/import/{importId}', [ProductImportController::class, 'show'])
                ->whereUuid('importId')->name('products.import.show');

            Route::resource('products', AdminProductController::class)->except(['show', 'destroy']);
            Route::patch('products/{product}/stock', [AdminProductController::class, 'adjustStock'])->name('products.stock');
            Route::patch('products/{product}/toggle', [AdminProductController::class, 'toggleActive'])->name('products.toggle');
        });

        Route::middleware('menu.perm:admin.categories.index')->group(function () {
            Route::resource('categories', CategoryController::class)->except(['show', 'destroy']);
            Route::patch('categories/{category}/toggle', [CategoryController::class, 'toggleActive'])->name('categories.toggle');
        });

        Route::get('stock', [StockController::class, 'index'])
            ->middleware('menu.perm:admin.stock.index')->name('stock.index');

        Route::middleware('menu.perm:admin.stock.restock')->group(function () {
            Route::get('stock/restock', [RestockController::class, 'index'])->name('stock.restock');
            Route::post('stock/restock', [RestockController::class, 'store'])->name('stock.restock.store');
        });

        Route::middleware('menu.perm:admin.stock.adjust')->group(function () {
            Route::get('stock/adjustments', [StockAdjustmentController::class, 'index'])->name('stock.adjust');
            Route::post('stock/adjustments', [StockAdjustmentController::class, 'store'])->name('stock.adjust.store');
        });

        Route::get('stock/history', [StockHistoryController::class, 'index'])
            ->middleware('menu.perm:admin.stock.history')->name('stock.history');

        // ---- Business (owner) ----
        Route::get('reports', [ReportController::class, 'index'])
            ->middleware('menu.perm:admin.reports')->name('reports');

        Route::get('reports/export/pdf', [ReportController::class, 'exportPdf'])
            ->middleware('menu.perm:admin.reports')->name('reports.export.pdf');
        Route::get('reports/export/excel', [ReportController::class, 'exportExcel'])
            ->middleware('menu.perm:admin.reports')->name('reports.export.excel');
        Route::get('reports/export/csv', SalesCsvExportController::class)
            ->middleware('menu.perm:admin.reports')->name('reports.export.csv');

        Route::get('transactions/{transaction}', [AdminTransactionController::class, 'show'])
            ->middleware('menu.perm:admin.transactions')->name('transactions.show');

        Route::get('transactions', [AdminTransactionController::class, 'index'])
            ->middleware('menu.perm:admin.transactions')->name('transactions');

        Route::resource('staff', StaffController::class)->except('show')
            ->middleware('menu.perm:admin.staff.index');

        Route::get('audit-logs', [AuditLogController::class, 'index'])
            ->middleware('menu.perm:admin.audit-logs')->name('audit-logs');

        Route::get('cancellation-requests', [CancellationRequestController::class, 'index'])
            ->middleware('menu.perm:admin.cancellation-requests')->name('cancellation-requests');
        Route::get('cancellation-requests/{cancellationRequest}', [CancellationRequestController::class, 'show'])
            ->whereNumber('cancellationRequest')
            ->middleware('menu.perm:admin.cancellation-requests')->name('cancellation-requests.show');
        Route::patch('cancellation-requests/{cancellationRequest}/approve', [CancellationRequestController::class, 'approve'])
            ->whereNumber('cancellationRequest')
            ->middleware('menu.perm:admin.cancellation-requests,approve')->name('cancellation-requests.approve');
        Route::patch('cancellation-requests/{cancellationRequest}/reject', [CancellationRequestController::class, 'reject'])
            ->whereNumber('cancellationRequest')
            ->middleware('menu.perm:admin.cancellation-requests,approve')->name('cancellation-requests.reject');

        Route::middleware('menu.perm:admin.settings')->group(function () {
            Route::get('settings', [SettingController::class, 'index'])->name('settings');
            Route::patch('settings', [SettingController::class, 'update'])->name('settings.update');
        });
    });
});

// =====================================================================
// POS AREA: login at /pos/login (cashier only)
// =====================================================================
Route::prefix('pos')->name('cashier.')->group(function () {

    // Login door
    Route::get('login', [CashierLoginController::class, 'create'])->name('login');
    Route::post('login', [CashierLoginController::class, 'store'])->name('login.store');
    Route::post('logout', [CashierLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'role:'.implode(',', Role::POS_ROLES)])->group(function () {

        Route::get('/', [PosController::class, 'index'])
            ->middleware('menu.perm:cashier.pos')->name('pos');

        Route::get('receipt/{transaction}', [TransactionController::class, 'receipt'])->name('receipt');

        Route::get('history', [TransactionController::class, 'index'])
            ->middleware('menu.perm:cashier.history')->name('history');

        Route::post('shift/open', [TransactionController::class, 'openShift'])
            ->middleware('menu.perm:cashier.pos')->name('shift.open');
        Route::post('shift/close', [TransactionController::class, 'closeShift'])->name('shift.close');
        Route::post('shift/opening-cash', [TransactionController::class, 'updateOpeningCash'])->name('shift.opening-cash');

        Route::middleware('menu.perm:cashier.cancel')->group(function () {
            Route::get('cancel', [CancelTransactionController::class, 'index'])->name('cancel');
            Route::post('cancel/{transaction}', [CancelTransactionController::class, 'store'])->name('cancel.store');
            Route::post('cancel/{transaction}/request', [CancelTransactionController::class, 'requestCancellation'])->name('cancel.request');
        });
    });
});

require __DIR__.'/auth.php';
