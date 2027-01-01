<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employee\EmployeeUiController;
use App\Http\Controllers\FileProxyController;
use App\Http\Controllers\Finance\FinancialOverviewController;
use App\Http\Controllers\Grn\GoodsReceivedNoteController;
use App\Http\Controllers\Notification\NotificationController;
use App\Http\Controllers\Notification\NotificationInboxController;
use App\Http\Controllers\Notification\NotificationLiveController;
use App\Http\Controllers\Product\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Stock\StockController;
use Feeder\Core\Helpers\Test;
use Illuminate\Support\Facades\Route;

// ----------------- Test Route for dropshipping-core package ----------------------------------------------
// Route::get('package-test', function () {
//     return Test::hello();
// });
// ---------------------------------------------------------------------------------------------------------

// ----------------- Test Route for template ---------------------------------------------------------------
Route::get('/test', function () {
    return view('test_index');
});
// ---------------------------------------------------------------------------------------------------------

// ----------------- Main Routes ---------------------------------------------------------------------------
Route::get('/main/dashboard', function () {
    return view('pages.main.dashboard');
});
// ----------------- Main Routes ---------------------------------------------------------------------------
Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'portal.account.accessible:SUPPLIER'])
    ->name('dashboard');

Route::get('/dashboard/sales', [DashboardController::class, 'salesData'])
    ->middleware(['auth', 'verified', 'portal.account.accessible:SUPPLIER'])
    ->name('dashboard.sales');

Route::get('/dashboard/top-products', [DashboardController::class, 'topProductsData'])
    ->middleware(['auth', 'verified', 'portal.account.accessible:SUPPLIER'])
    ->name('dashboard.top-products');

Route::middleware(['auth', 'portal.account.accessible:SUPPLIER'])->group(function () {
    Route::get('/no-access', function () {
        return view('pages.auth.no-access');
    })->name('portal.no-access');

    Route::get('/files/{uuid}/thumbnail/{size?}', [FileProxyController::class, 'thumbnail'])
        ->where([
            'uuid' => '[A-Za-z0-9]+',
            'size' => 'sm|md|lg',
        ])
        ->name('files.thumbnail');

    Route::get('/files/{uuid}/view', [FileProxyController::class, 'view'])
        ->where('uuid', '[A-Za-z0-9]+')
        ->name('files.view');

    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products');
    Route::get('/products/index', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.index');
    Route::get('/products/list', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.list');
    Route::get('/products/create', [ProductController::class, 'create'])
        ->middleware('permission:products.create')
        ->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('products.store');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.show');
    Route::get('/products/{product}/details', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.details');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
        ->middleware('permission:products.update')
        ->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])
        ->middleware('permission:products.update')
        ->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete')
        ->name('products.destroy');
    Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate'])
        ->middleware('permission:products.update')
        ->name('products.deactivate');
    Route::post('/products/{product}/activate', [ProductController::class, 'activate'])
        ->middleware('permission:products.update')
        ->name('products.activate');

    Route::get('/grns', [GoodsReceivedNoteController::class, 'index'])
        ->middleware('permission:grns.view')
        ->name('grns.index');
    Route::get('/grns/create', [GoodsReceivedNoteController::class, 'create'])
        ->middleware('permission:grns.create')
        ->name('grns.create');
    Route::post('/grns', [GoodsReceivedNoteController::class, 'store'])
        ->middleware('permission:grns.create')
        ->name('grns.store');
    Route::get('/grns/{grn}', [GoodsReceivedNoteController::class, 'show'])
        ->middleware('permission:grns.view')
        ->name('grns.show');
    Route::get('/grns/{grn}/edit', [GoodsReceivedNoteController::class, 'edit'])
        ->middleware('permission:grns.update')
        ->name('grns.edit');
    Route::put('/grns/{grn}', [GoodsReceivedNoteController::class, 'update'])
        ->middleware('permission:grns.update')
        ->name('grns.update');
    Route::delete('/grns/{grn}', [GoodsReceivedNoteController::class, 'destroy'])
        ->middleware('permission:grns.delete')
        ->name('grns.destroy');

    Route::get('/stock', [StockController::class, 'index'])
        ->middleware('permission:stock.view')
        ->name('stock.index');

    Route::get('/finance/overview', [FinancialOverviewController::class, 'index'])
        ->middleware('permission:finance.overview.view')
        ->name('finance.overview');

    Route::get('/finance/overview/batches/{batch}', [FinancialOverviewController::class, 'showBatch'])
        ->middleware('permission:finance.overview.view')
        ->name('finance.batches.show');

    Route::prefix('notifications')
        ->name('notifications.')
        ->group(function () {
            Route::get('/live', NotificationLiveController::class)
                ->middleware('permission:notifications.view')
                ->name('live');

            Route::prefix('inbox')
                ->name('inbox.')
                ->middleware('permission:notifications.view')
                ->group(function () {
                    Route::get('/', [NotificationInboxController::class, 'index'])
                        ->name('index');

                    Route::get('/{notification}', [NotificationInboxController::class, 'show'])
                        ->where('notification', '[A-Za-z0-9]+')
                        ->name('show');

                    Route::post('/{notification}/read', [NotificationInboxController::class, 'markRead'])
                        ->where('notification', '[A-Za-z0-9]+')
                        ->name('read');
                });

            Route::get('/', [NotificationController::class, 'index'])
                ->middleware('permission:notifications.view')
                ->name('index');

            Route::get('/create', [NotificationController::class, 'create'])
                ->middleware('permission:notifications.create')
                ->name('create');

            Route::post('/', [NotificationController::class, 'store'])
                ->middleware('permission:notifications.create')
                ->name('store');

            Route::get('/{notification}', [NotificationController::class, 'show'])
                ->middleware('permission:notifications.view')
                ->name('show');

            Route::get('/{notification}/edit', [NotificationController::class, 'edit'])
                ->middleware('permission:notifications.create')
                ->name('edit');

            Route::put('/{notification}', [NotificationController::class, 'update'])
                ->middleware('permission:notifications.create')
                ->name('update');
        });

    require __DIR__.'/orders.php';
    require __DIR__.'/reorder-desk.php';

    Route::prefix('employees')->group(function () {
        Route::get('/', [EmployeeUiController::class, 'index'])
            ->middleware('permission:employees.view')
            ->name('ui.employees.index');

        Route::get('/create', [EmployeeUiController::class, 'create'])
            ->middleware('permission:employees.create')
            ->name('ui.employees.create');

        Route::post('/', [EmployeeUiController::class, 'store'])
            ->middleware('permission:employees.create')
            ->name('ui.employees.store');

        Route::get('/{employee}', [EmployeeUiController::class, 'show'])
            ->middleware('permission:employees.view')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.show');

        Route::get('/{employee}/edit', [EmployeeUiController::class, 'edit'])
            ->middleware('permission:employees.update')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.edit');

        Route::match(['put', 'patch'], '/{employee}', [EmployeeUiController::class, 'update'])
            ->middleware('permission:employees.update')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.update');

        Route::post('/{employee}/activate', [EmployeeUiController::class, 'activate'])
            ->middleware('permission:employees.activate')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.activate');

        Route::post('/{employee}/deactivate', [EmployeeUiController::class, 'deactivate'])
            ->middleware('permission:employees.deactivate')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.deactivate');

        Route::post('/{employee}/permissions', [EmployeeUiController::class, 'updatePermissions'])
            ->middleware('permission:employees.permissions.update')
            ->where('employee', '[A-Za-z0-9-]+')
            ->name('ui.employees.permissions.update');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/registration.php';
require __DIR__.'/auth.php';
