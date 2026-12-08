<?php

use Illuminate\Support\Facades\Route;
use Modules\ZatcaIntegrationKsa\Http\Controllers\ZatcaController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

$tenancyMiddleware = config('database.connections.saleprosaas_landlord')
    ? [InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]
    : [];

Route::middleware(array_merge($tenancyMiddleware, ['common', 'auth', 'active', 'module.access:zatcaintegrationksa']))
    ->prefix('zatca-ksa')
    ->name('zatca.ksa.')
    ->group(function (): void {
        Route::get('/', [ZatcaController::class, 'index'])->name('dashboard');
        Route::get('/settings', [ZatcaController::class, 'settings'])->name('settings');
        Route::put('/settings/mode', [ZatcaController::class, 'updateMode'])->name('settings.mode');
        Route::put('/settings/charge-taxes', [ZatcaController::class, 'updateChargeTaxes'])->name('settings.charge-taxes');
        Route::put('/settings/tax-categories', [ZatcaController::class, 'updateTaxCategory'])->name('settings.tax-categories');
        Route::post('/egs', [ZatcaController::class, 'storeEgs'])->name('egs.store');
        Route::put('/egs/{egs}', [ZatcaController::class, 'updateEgs'])->name('egs.update');
        Route::put('/egs/{egs}/activation', [ZatcaController::class, 'activation'])->name('egs.activation');
        Route::post('/egs/{egs}/prepare-environment', [ZatcaController::class, 'prepareEnvironment'])->name('egs.prepare-environment');
        Route::post('/egs/{egs}/prepare-both', [ZatcaController::class, 'prepareBothInvoiceTypes'])->name('egs.prepare-both');
        Route::post('/egs/{egs}/make-active', [ZatcaController::class, 'makeActive'])->name('egs.make-active');
        Route::post('/egs/{egs}/compliance', [ZatcaController::class, 'compliance'])->name('egs.compliance');
        Route::post('/egs/{egs}/compliance-checks', [ZatcaController::class, 'complianceChecks'])->name('egs.compliance-checks');
        Route::post('/egs/{egs}/production', [ZatcaController::class, 'production'])->name('egs.production');
        Route::post('/egs/{egs}/renew', [ZatcaController::class, 'renew'])->name('egs.renew');
        Route::get('/documents', [ZatcaController::class, 'documents'])->name('documents');
        Route::post('/returns/{sale}/preview', [ZatcaController::class, 'returnPreview'])->name('returns.preview');
        Route::post('/sales/preview', [ZatcaController::class, 'salePreview'])->name('sales.preview');
        Route::post('/documents/{document}/retry', [ZatcaController::class, 'retry'])->name('documents.retry');
        Route::get('/documents/{document}/print', [ZatcaController::class, 'print'])->name('documents.print');
        Route::get('/documents/{document}/xml', [ZatcaController::class, 'xml'])->name('documents.xml');
    });
