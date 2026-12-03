<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PaymentGatewaySettingsController;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PackagePurchaseController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit-logs.view');
    Route::get('/organizations/export', [OrganizationController::class, 'export'])->middleware('can:organizations.view');
    Route::post('/organizations/bulk', [OrganizationController::class, 'bulk'])->middleware('can:organizations.manage');
    Route::apiResource('organizations', OrganizationController::class)->only(['index', 'show'])->middleware('can:organizations.view');
    Route::apiResource('organizations', OrganizationController::class)->only(['store', 'update', 'destroy'])->middleware('can:organizations.manage');
    Route::apiResource('agents', AgentController::class)->middleware('can:agents.manage');
    Route::middleware('can:finance.view')->group(function () {
        Route::get('/finance/agents', [FinanceController::class, 'agents']);
        Route::get('/finance/ledger/export', [FinanceController::class, 'exportLedger']);
        Route::get('/finance/report', [FinanceController::class, 'index']);
        Route::get('/finance/report/export', [FinanceController::class, 'export']);
    });
    Route::middleware('can:campaigns.manage')->group(function () {
        Route::apiResource('campaigns', CampaignController::class)->only(['index', 'show', 'store']);
        Route::get('/campaigns/{campaign}/contacts', [CampaignController::class, 'contacts']);
        Route::get('/campaigns/{campaign}/report', [CampaignController::class, 'export']);
        Route::post('/campaigns/{campaign}/start', [CampaignController::class, 'start']);
        Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause']);
        Route::post('/campaigns/{campaign}/stop', [CampaignController::class, 'stop']);
    });
    Route::apiResource('packages', PackageController::class)
        ->except('show')
        ->middleware('can:packages.manage');

    Route::get('/package-purchases', [PackagePurchaseController::class, 'index'])->middleware('can:payments.manage');
    Route::get('/payment-gateway-settings', [PaymentGatewaySettingsController::class, 'show'])->middleware('can:payment-settings.manage');
    Route::patch('/payment-gateway-settings', [PaymentGatewaySettingsController::class, 'update'])->middleware('can:payment-settings.manage');
    Route::post('/organizations/{organization}/purchases', [PackagePurchaseController::class, 'store'])
        ->middleware('can:payments.manage');
});
Route::post('/webhooks/stripe', StripeWebhookController::class);
