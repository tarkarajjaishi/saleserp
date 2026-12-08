<?php

use Illuminate\Support\Facades\Route;
use Modules\AIAssistant\Http\Controllers\AIAssistantController;
use Modules\AIAssistant\Http\Controllers\StructuredPromptController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Modules\AIAssistant\Http\Controllers\AIConversationController;

// 1. Determine if this is a SaaS Landlord environment
$isSaaS = (bool) config('database.connections.saleprosaas_landlord');

// 2. Build Tenancy middleware array dynamically
$tenancyMiddleware = $isSaaS ? [InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class] : [];

// ==========================================
// ADMIN/COMMON ROUTES
// ==========================================
$middlewares = array_merge(
    $tenancyMiddleware,
    ['common', 'auth', 'active', 'module.access:aiassistant', 'permission:ai-assistant-index', 'throttle:ai-assistant']
); 
 
Route::prefix('ai')->name('ai-assistant.')->middleware($middlewares)->group(function () {
    Route::get('ai-assistant', [AIAssistantController::class, 'index'])->name('index');

    // Structured prompt endpoint — POST /ai-assistant/prompt
    // Accepts a single 'prompt' string. All context is derived server-side.
    Route::post('ai-assistant/prompt', StructuredPromptController::class)->name('prompt');

    // Questions & Suggestions API
    Route::get('ai-assistant/api/questions', [\Modules\AIAssistant\Http\Controllers\StructuredQuestionController::class, 'index'])->name('questions.index');

    // Proactive Insights Feed API
    Route::get('ai-assistant/api/insights', [\Modules\AIAssistant\Http\Controllers\InsightController::class, 'index'])->name('insights.index');
    Route::get('ai-assistant/api/insights/{key}', [\Modules\AIAssistant\Http\Controllers\InsightController::class, 'show'])->name('insights.show');

    // Conversation Endpoints
    Route::prefix('ai-assistant/api/conversations')->group(function () {
        Route::get('/', [AIConversationController::class, 'index'])->name('conversations.index');
        Route::post('/', [AIConversationController::class, 'store'])->name('conversations.store');
        Route::get('{id}', [AIConversationController::class, 'show'])->name('conversations.show');
        Route::post('{id}/prompt', [AIConversationController::class, 'appendPrompt'])->name('conversations.prompt');
        Route::delete('{id}', [AIConversationController::class, 'destroy'])->name('conversations.destroy');
    });

    // Phase 3 BYOK Provider Settings Endpoints
    Route::prefix('ai-assistant/api/providers')->name('providers.')->group(function () {
        Route::get('/', [\Modules\AIAssistant\Http\Controllers\ProviderSettingController::class, 'index'])->name('index');
        Route::put('{provider}', [\Modules\AIAssistant\Http\Controllers\ProviderSettingController::class, 'update'])->name('update');
        Route::post('{provider}/disable', [\Modules\AIAssistant\Http\Controllers\ProviderSettingController::class, 'disable'])->name('disable');
    });

    // Configurable Agents Endpoints
    Route::prefix('ai-assistant/api/agents')->name('agents.')->group(function () {
        Route::get('/', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'index'])->name('index');
        Route::get('capabilities', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'capabilities'])->name('capabilities');
        Route::post('/', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'store'])->name('store');
        Route::get('{id}', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'show'])->name('show');
        Route::put('{id}', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'update'])->name('update');
        Route::delete('{id}', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'destroy'])->name('destroy');
        Route::match(['patch', 'post'], '{id}/toggle-status', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('{id}/toggle', [\Modules\AIAssistant\Http\Controllers\AgentController::class, 'toggleStatus'])->name('toggle');
    });
});


