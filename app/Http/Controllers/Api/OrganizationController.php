<?php

namespace App\Http\Controllers\Api;

use App\Actions\Organizations\ListOrganizationsAction;
use App\Actions\Organizations\SaveOrganizationAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveOrganizationRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request, ListOrganizationsAction $action): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'loss_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $finance = $request->user()->can(Permission::FinanceView->value);
        $canSeeCredits = $request->user()->can(Permission::PaymentsManage->value);
        abort_if(! $finance && ($filters['loss_only'] ?? false), 403);

        $page = $action->execute($filters, $finance)->through(function (Organization $org) use ($finance, $canSeeCredits) {
            $row = $org->toArray();

            if (! $canSeeCredits) {
                unset($row['wallet_credits']);
            }

            if ($finance) {
                $row['revenue_cents'] = (int) $org->revenue_cents;
                $row['cost_cents'] = (int) $org->cost_cents;
                $row['profit_cents'] = $row['revenue_cents'] - $row['cost_cents'];
            }

            return $row;
        });

        return response()->json($page);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        $organization->load('agents');

        if (! $request->user()->can(Permission::PaymentsManage->value)) {
            $organization->makeHidden('wallet_credits');
        }

        return response()->json($organization);
    }

    public function store(SaveOrganizationRequest $request, SaveOrganizationAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated()), 201);
    }

    public function update(SaveOrganizationRequest $request, Organization $organization, SaveOrganizationAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $organization));
    }
}
