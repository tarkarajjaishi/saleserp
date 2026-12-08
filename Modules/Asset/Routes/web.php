<?php

use Illuminate\Support\Facades\Route;
use Modules\Asset\Http\Controllers\AssetController;
use Modules\Asset\Http\Controllers\AssetOperationsController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

$tenancyMiddleware = config('database.connections.saleprosaas_landlord')
    ? [InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class] : [];

Route::prefix('assets')->name('assets.')->middleware(array_merge($tenancyMiddleware, [
    'web', 'common', 'auth', 'active', 'warehouse.access', 'module.access:asset',
]))->group(function () {
    Route::get('/', [AssetController::class, 'dashboard'])->name('dashboard');
    Route::get('register', [AssetController::class, 'index'])->name('index');
    Route::get('register/create', [AssetController::class, 'create'])->name('create');
    Route::post('register', [AssetController::class, 'store'])->name('store');
    Route::get('register/{asset}/image', [AssetController::class, 'image'])->name('image');
    Route::get('register/{asset}', [AssetController::class, 'show'])->name('show');
    Route::get('register/{asset}/edit', [AssetController::class, 'edit'])->name('edit');
    Route::put('register/{asset}', [AssetController::class, 'update'])->name('update');
    Route::get('categories', [AssetController::class, 'categories'])->name('categories');
    Route::post('categories', [AssetController::class, 'storeCategory'])->name('categories.store');
    Route::put('categories/{category}', [AssetController::class, 'updateCategory'])->name('categories.update');
    Route::delete('categories/{category}', [AssetController::class, 'destroyCategory'])->name('categories.destroy');

    Route::get('allocations', [AssetOperationsController::class, 'allocations'])->name('allocations');
    Route::post('allocations', [AssetOperationsController::class, 'allocate'])->name('allocations.store');
    Route::post('allocations/{allocation}/revoke', [AssetOperationsController::class, 'revoke'])->name('allocations.revoke');
    Route::get('revocations', [AssetOperationsController::class, 'revocations'])->name('revocations');
    Route::get('maintenance', [AssetOperationsController::class, 'maintenance'])->name('maintenance');
    Route::post('maintenance', [AssetOperationsController::class, 'storeMaintenance'])->name('maintenance.store');
    Route::get('maintenance/{maintenance}/attachment', [AssetOperationsController::class, 'attachment'])->name('maintenance.attachment');
    Route::patch('maintenance/{maintenance}', [AssetOperationsController::class, 'updateMaintenance'])->name('maintenance.update');
});
