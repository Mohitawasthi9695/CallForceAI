<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\OrganizationController;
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
    Route::apiResource('organizations', OrganizationController::class)->only(['index', 'show'])->middleware('can:organizations.view');
    Route::apiResource('organizations', OrganizationController::class)->only(['store', 'update'])->middleware('can:organizations.manage');
    Route::apiResource('agents', AgentController::class)->middleware('can:agents.manage');
    Route::middleware('can:finance.view')->group(function () {
        Route::get('/finance/report', [FinanceController::class, 'index']);
        Route::get('/finance/report/export', [FinanceController::class, 'export']);
    });
    Route::middleware('can:campaigns.manage')->group(function () {
        Route::apiResource('campaigns', CampaignController::class)->only(['index', 'show', 'store']);
        Route::post('/campaigns/{campaign}/start', [CampaignController::class, 'start']);
    });
    Route::apiResource('packages', PackageController::class)
        ->except('show')
        ->middleware('can:packages.manage');

    Route::post('/organizations/{organization}/purchases', [PackagePurchaseController::class, 'store'])
        ->middleware('can:payments.manage');
});
Route::post('/webhooks/stripe', StripeWebhookController::class);
