<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\AgentController;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view');
    Route::apiResource('organizations', OrganizationController::class)->only(['index', 'show'])->middleware('can:organizations.view');
    Route::apiResource('organizations', OrganizationController::class)->only(['store', 'update'])->middleware('can:organizations.manage');
    Route::apiResource('agents', AgentController::class)->middleware('can:agents.manage');
});
