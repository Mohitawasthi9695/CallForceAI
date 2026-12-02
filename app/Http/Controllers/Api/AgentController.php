<?php

namespace App\Http\Controllers\Api;

use App\Actions\Agents\DeleteAgentAction;
use App\Actions\Agents\SaveAgentAction;
use App\Enums\AgentDirection;
use App\Enums\CallType;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAgentRequest;
use App\Models\Agent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['nullable', 'integer'],
            'direction' => ['nullable', Rule::enum(AgentDirection::class)],
            'call_type' => ['nullable', Rule::enum(CallType::class)],
            'status' => ['nullable', 'in:active,inactive'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $agents = Agent::query()
            ->with('organization:id,name')
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->whereLike('name', "%{$v}%"))
            ->when($filters['organization_id'] ?? null, fn ($q, $v) => $q->where('organization_id', $v))
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->when($filters['call_type'] ?? null, fn ($q, $v) => $q->where('call_type', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('is_active', $v === 'active'))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($agents);
    }

    public function show(Agent $agent): JsonResponse
    {
        return response()->json($agent->load('organization:id,name'));
    }

    public function store(SaveAgentRequest $request, SaveAgentAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated()), 201);
    }

    public function update(SaveAgentRequest $request, Agent $agent, SaveAgentAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $agent));
    }

    public function destroy(Agent $agent, DeleteAgentAction $action): Response
    {
        $action->execute($agent);

        return response()->noContent();
    }
}