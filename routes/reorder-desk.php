<?php

use App\Http\Controllers\ReorderDesk\ReorderDeskController;
use App\Http\Controllers\ReorderDesk\ReorderDeskUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('reorder-desk-users')->group(function () {
    Route::get('/', [ReorderDeskUserController::class, 'index'])
        ->middleware('permission:reorder-desk-users.view')
        ->name('reorder-desk-users.index');

    Route::get('/create', [ReorderDeskUserController::class, 'create'])
        ->middleware('permission:reorder-desk-users.create')
        ->name('reorder-desk-users.create');

    Route::post('/', [ReorderDeskUserController::class, 'store'])
        ->middleware('permission:reorder-desk-users.create')
        ->name('reorder-desk-users.store');

    Route::get('/{user}', [ReorderDeskUserController::class, 'show'])
        ->middleware('permission:reorder-desk-users.view')
        ->where('user', '[A-Za-z0-9]+')
        ->name('reorder-desk-users.show');

    Route::get('/{user}/edit', [ReorderDeskUserController::class, 'edit'])
        ->middleware('permission:reorder-desk-users.update')
        ->where('user', '[A-Za-z0-9]+')
        ->name('reorder-desk-users.edit');

    Route::match(['put', 'patch'], '/{user}', [ReorderDeskUserController::class, 'update'])
        ->middleware('permission:reorder-desk-users.update')
        ->where('user', '[A-Za-z0-9]+')
        ->name('reorder-desk-users.update');

    Route::post('/{user}/activate', [ReorderDeskUserController::class, 'activate'])
        ->middleware('permission:reorder-desk-users.activate')
        ->where('user', '[A-Za-z0-9]+')
        ->name('reorder-desk-users.activate');

    Route::post('/{user}/deactivate', [ReorderDeskUserController::class, 'deactivate'])
        ->middleware('permission:reorder-desk-users.deactivate')
        ->where('user', '[A-Za-z0-9]+')
        ->name('reorder-desk-users.deactivate');
});

Route::prefix('reorder-desk')->group(function () {
    Route::get('/', [ReorderDeskController::class, 'index'])
        ->middleware('permission:reorder-desk.view')
        ->name('reorder-desk.index');

    Route::get('/search', [ReorderDeskController::class, 'search'])
        ->middleware('permission:reorder-desk.view')
        ->name('reorder-desk.search');

    Route::get('/orders/create', [ReorderDeskController::class, 'create'])
        ->middleware('permission:reorder-desk.create')
        ->name('reorder-desk.create');

    Route::post('/orders', [ReorderDeskController::class, 'store'])
        ->middleware('permission:reorder-desk.create')
        ->name('reorder-desk.store');

    Route::get('/orders/{order}/reorder', [ReorderDeskController::class, 'reorder'])
        ->middleware('permission:reorder-desk.create')
        ->where('order', '[A-Za-z0-9-]+')
        ->name('reorder-desk.reorder');

    Route::post('/orders/{order}/reorder', [ReorderDeskController::class, 'storeReorder'])
        ->middleware('permission:reorder-desk.create')
        ->where('order', '[A-Za-z0-9-]+')
        ->name('reorder-desk.reorder.store');
});
