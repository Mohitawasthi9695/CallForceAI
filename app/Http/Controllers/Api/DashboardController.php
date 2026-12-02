<?php

namespace App\Http\Controllers\Api;

use App\Actions\Dashboard\GetDashboardStatsAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GetDashboardStatsAction $action): JsonResponse
    {
        return response()->json( $action->execute($request->user()->can(Permission::FinanceView->value)));
    }
}