<?php

namespace App\Http\Controllers\Api;

use App\Actions\Organizations\ListOrganizationsAction;
use App\Actions\Organizations\ManageOrganizationsAction;
use App\Actions\Organizations\SaveOrganizationAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveOrganizationRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizationController extends Controller
{
    public function index(Request $request, ListOrganizationsAction $action): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'loss_only' => ['nullable', 'boolean'],
            'profit_only' => ['nullable', 'boolean'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'sms_enabled' => ['nullable', 'boolean'],
            'call_transfer_enabled' => ['nullable', 'boolean'],
            'caller_memory_enabled' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        if (($filters['loss_only'] ?? false) && ($filters['profit_only'] ?? false)) {
            throw ValidationException::withMessages(['profit_only' => 'Choose either profit-making or loss-making organizations.']);
        }

        $finance = $request->user()->can(Permission::FinanceView->value);
        $canSeeCredits = $request->user()->can(Permission::PaymentsManage->value);
        abort_if(! $finance && (($filters['loss_only'] ?? false) || ($filters['profit_only'] ?? false)), 403);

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
        $organization->load(['agents:id,organization_id,name,phone_number,direction,call_type,is_active']);
        $user = $request->user();

        $data = [
            'organization' => $organization->makeHidden(
                $user->can(Permission::PaymentsManage->value) ? [] : ['wallet_credits'],
            ),
            'agents' => $organization->agents,
        ];

        if ($user->can(Permission::PaymentsManage->value)) {
            $data['purchases'] = $organization->purchases()
                ->with('package:id,name')
                ->latest('id')
                ->limit(20)
                ->get();
        }

        if ($user->can(Permission::FinanceView->value)) {
            $data['transactions'] = $organization->callTransactions()
                ->with('agent:id,name')
                ->latest('occurred_at')
                ->limit(20)
                ->get();
        }

        return response()->json($data);
    }

    public function store(SaveOrganizationRequest $request, SaveOrganizationAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated()), 201);
    }

    public function update(SaveOrganizationRequest $request, Organization $organization, SaveOrganizationAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $organization));
    }

    public function destroy(Organization $organization, ManageOrganizationsAction $action): JsonResponse
    {
        $action->delete($organization);

        return response()->json(['deleted' => true]);
    }

    public function bulk(Request $request, ManageOrganizationsAction $action): JsonResponse
    {
        $data = $request->validate([
            'organization_ids' => ['required', 'array', 'min:1', 'max:100'],
            'organization_ids.*' => ['required', 'integer', 'distinct', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'operation' => ['required', 'in:activate,deactivate,delete'],
        ]);

        $count = $action->bulk($data['organization_ids'], $data['operation']);

        return response()->json(['affected' => $count]);
    }

    public function export(Request $request, ListOrganizationsAction $action): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'loss_only' => ['nullable', 'boolean'],
            'profit_only' => ['nullable', 'boolean'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'sms_enabled' => ['nullable', 'boolean'],
            'call_transfer_enabled' => ['nullable', 'boolean'],
            'caller_memory_enabled' => ['nullable', 'boolean'],
        ]);

        if (($filters['loss_only'] ?? false) && ($filters['profit_only'] ?? false)) {
            throw ValidationException::withMessages(['profit_only' => 'Choose either profit-making or loss-making organizations.']);
        }

        $user = $request->user();
        abort_if(! $user->can(Permission::FinanceView->value)
            && (($filters['loss_only'] ?? false) || ($filters['profit_only'] ?? false)), 403);
        $query = $action->query($filters, $user->can(Permission::FinanceView->value))
            ->orderBy('id');
        $includeCredits = $user->can(Permission::PaymentsManage->value);
        $includeFinance = $user->can(Permission::FinanceView->value);

        return response()->streamDownload(function () use ($query, $includeCredits, $includeFinance): void {
            $output = fopen('php://output', 'w');
            $headers = ['Name', 'Email', 'Phone', 'Status', 'SMS', 'Call transfer', 'Caller memory', 'Agents'];

            if ($includeCredits) {
                $headers[] = 'Wallet credits';
            }

            if ($includeFinance) {
                array_push($headers, 'Revenue cents', 'Cost cents', 'Profit cents');
            }

            fputcsv($output, $headers, ',', '"', '');

            foreach ($query->cursor() as $organization) {
                $row = [
                    $this->safeCsvValue($organization->name),
                    $this->safeCsvValue($organization->email),
                    $this->safeCsvPhone($organization->phone),
                    $organization->is_active ? 'active' : 'inactive',
                    $organization->sms_enabled ? 'yes' : 'no',
                    $organization->call_transfer_enabled ? 'yes' : 'no',
                    $organization->caller_memory_enabled ? 'yes' : 'no',
                    $organization->agents_count,
                ];

                if ($includeCredits) {
                    $row[] = $organization->wallet_credits;
                }

                if ($includeFinance) {
                    $revenue = (int) $organization->revenue_cents;
                    $cost = (int) $organization->cost_cents;
                    array_push($row, $revenue, $cost, $revenue - $cost);
                }

                fputcsv($output, $row, ',', '"', '');
            }

            fclose($output);
        }, 'organizations.csv', ['Content-Type' => 'text/csv']);
    }

    private function safeCsvValue(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value ?? '') ? "'".$value : (string) $value;
    }

    private function safeCsvPhone(?string $phone): string
    {
        if (preg_match('/^\+[1-9]\d{7,14}$/', $phone ?? '')) {
            return '="'.$phone.'"';
        }

        return $this->safeCsvValue($phone);
    }
}
