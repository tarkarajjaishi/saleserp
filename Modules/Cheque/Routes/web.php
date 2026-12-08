<?php

use Illuminate\Support\Facades\Route;
use Modules\Cheque\Http\Controllers\ChequeManagementController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

$tenancyMiddleware = config('database.connections.saleprosaas_landlord')
    ? [InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class] : [];

Route::middleware(array_merge($tenancyMiddleware, [
    'web', 'common', 'auth', 'active', 'warehouse.access', 'module.access:cheque',
]))->group(function () {
    Route::get('cheques', [ChequeManagementController::class, 'dashboard'])->name('cheques.dashboard');
    Route::get('cheques/{direction}', [ChequeManagementController::class, 'listing'])
        ->where('direction', 'received|issued')->name('cheques.list');
    Route::patch('cheques/{direction}/{cheque}/details', [ChequeManagementController::class, 'updateDetails'])
        ->where('direction', 'received|issued')->name('cheques.details');
    Route::patch('cheques/{direction}/{cheque}/assignee', [ChequeManagementController::class, 'updateAssignee'])
        ->where('direction', 'received|issued')->name('cheques.assignee');
    Route::patch('cheques/{direction}/{cheque}/status', [ChequeManagementController::class, 'updateStatus'])
        ->where('direction', 'received|issued')->name('cheques.status');
});
