<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\CustomerController as AdminCustomer;
use App\Http\Controllers\Admin\PackageController as AdminPackage;
use App\Http\Controllers\Admin\ReportController as AdminReport;
use App\Http\Controllers\Admin\SettingController as AdminSetting;
use App\Http\Controllers\Admin\IwcOrderController as AdminIwcOrder;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboard;
use App\Http\Controllers\Customer\IwcController;

Route::get('/', function () {
    return redirect()->route('login');
});

// Guest Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Admin Routes
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');
    
    // Customers
    Route::get('/customers', [AdminCustomer::class, 'index'])->name('customers.index');
    Route::post('/customers', [AdminCustomer::class, 'store'])->name('customers.store');
    Route::post('/customers/{customer}/balance', [AdminCustomer::class, 'addBalance'])->name('customers.balance');
    Route::delete('/customers/{customer}', [AdminCustomer::class, 'destroy'])->name('customers.destroy');

    // Packages & Assignment
    Route::get('/packages', [AdminPackage::class, 'index'])->name('packages.index');
    Route::get('/packages/import', [AdminPackage::class, 'showImportPage'])->name('packages.import');
    Route::get('/packages/products-json', [AdminPackage::class, 'productsJson'])->name('packages.products-json');
    Route::post('/packages/sync', [AdminPackage::class, 'sync'])->name('packages.sync');
    Route::post('/packages/sync-chunked', [AdminPackage::class, 'syncChunked'])->name('packages.sync-chunked');
    Route::post('/packages/import-price-list', [AdminPackage::class, 'importPriceList'])->name('packages.import-price-list');
    Route::post('/packages/import-upload', [AdminPackage::class, 'importUpload'])->name('packages.import-upload');
    Route::post('/packages/assign', [AdminPackage::class, 'assign'])->name('packages.assign');
    Route::post('/packages/assignment/bulk-delete', [AdminPackage::class, 'bulkRemoveAssignments'])->name('packages.assignment.bulk-delete');
    Route::post('/packages/truncate-all', [AdminPackage::class, 'truncateAll'])->name('packages.truncate-all');
    Route::delete('/packages/{product}', [AdminPackage::class, 'destroy'])->name('packages.destroy');
    Route::delete('/packages/assignment/{assignment}', [AdminPackage::class, 'removeAssignment'])->name('packages.removeAssignment');

    // Reports & Profit
    Route::get('/reports', [AdminReport::class, 'index'])->name('reports.index');
    Route::get('/orders/{order}/live-status', [AdminReport::class, 'liveStatus'])->name('orders.live-status');

    // Settings & API Credentials
    Route::get('/settings', [AdminSetting::class, 'index'])->name('settings.index');
    Route::post('/settings', [AdminSetting::class, 'update'])->name('settings.update');
    // Branches & Customer Password Reset
    Route::post('/customers/{customer}/branches', [AdminCustomer::class, 'storeBranch'])->name('customers.branches.store');
    Route::post('/customers/{customer}/password', [AdminCustomer::class, 'updatePassword'])->name('customers.password');
    Route::delete('/branches/{branch}', [AdminCustomer::class, 'destroyBranch'])->name('branches.destroy');

    // IWC Tour Orders Management (Edit stuck orders, Retry IWC, Stripe Refund, Sync Status)
    Route::get('/iwc-orders', [AdminIwcOrder::class, 'index'])->name('iwc-orders.index');
    Route::put('/iwc-orders/{id}', [AdminIwcOrder::class, 'update'])->name('iwc-orders.update');
    Route::post('/iwc-orders/{id}/retry-iwc', [AdminIwcOrder::class, 'retryIwc'])->name('iwc-orders.retry-iwc');
    Route::post('/iwc-orders/{id}/refund', [AdminIwcOrder::class, 'refund'])->name('iwc-orders.refund');
    Route::post('/iwc-orders/{id}/sync-status', [AdminIwcOrder::class, 'syncStatus'])->name('iwc-orders.sync-status');
});

// Authenticated Shared Profile Routes
Route::middleware('auth')->group(function () {
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/info', [\App\Http\Controllers\ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/password', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password');
});

// Customer & Branch User Shared Routes
Route::middleware(['auth'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/dashboard', [CustomerDashboard::class, 'index'])->name('dashboard');
    Route::get('/orders', [CustomerDashboard::class, 'orders'])->name('orders.index');
    Route::post('/buy', [CustomerDashboard::class, 'buyPackage'])->name('buy');
    Route::get('/orders/{order}/usage', [CustomerDashboard::class, 'getUsageInfo'])->name('orders.usage');
    
    // IWC Tours & Experiences (Credit Card / Stripe)
    Route::prefix('tours')->name('iwc.')->group(function () {
        Route::get('/', [IwcController::class, 'index'])->name('index');
        Route::post('/sync', [IwcController::class, 'sync'])->name('sync');
        Route::get('/orders', [IwcController::class, 'orders'])->name('orders');
        Route::post('/orders/{id}/retry-iwc', [IwcController::class, 'retryIwc'])->name('orders.retry-iwc');
        Route::post('/orders/{id}/refresh-status', [IwcController::class, 'refreshStatus'])->name('orders.refresh-status');
        Route::get('/orders/{id}/detail', [IwcController::class, 'orderDetail'])->name('orders.detail');
        Route::get('/{id}', [IwcController::class, 'show'])->name('show');
        Route::get('/{id}/availability', [IwcController::class, 'getAvailability'])->name('availability');
        Route::post('/checkout', [IwcController::class, 'checkout'])->name('checkout');
        Route::get('/stripe/{orderNo}/success', [IwcController::class, 'stripeSuccess'])->name('stripe.success');
        Route::get('/stripe/{orderNo}/cancel', [IwcController::class, 'stripeCancel'])->name('stripe.cancel');
    });
    
    // Branches & Staff Management (Only for main Customer role)
    Route::get('/reports', [\App\Http\Controllers\Customer\ReportController::class, 'index'])->name('reports.index');
    Route::get('/branches', [\App\Http\Controllers\Customer\BranchController::class, 'index'])->name('branches.index');
    Route::post('/branches', [\App\Http\Controllers\Customer\BranchController::class, 'store'])->name('branches.store');
    Route::post('/branches/{branch}/staff', [\App\Http\Controllers\Customer\BranchController::class, 'storeStaff'])->name('branches.staff.store');
    Route::delete('/staff/{staff}', [\App\Http\Controllers\Customer\BranchController::class, 'destroyStaff'])->name('branches.staff.destroy');
    Route::delete('/branches/{branch}', [\App\Http\Controllers\Customer\BranchController::class, 'destroy'])->name('branches.destroy');
});
