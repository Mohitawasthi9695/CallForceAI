<?php

namespace App\Http\Controllers\Api;

use App\Actions\Campaigns\CreateCampaignAction;
use App\Actions\Campaigns\StartCampaignAction;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Campaign;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index()
    {
        return Campaign::with('organization:id,name', 'agent:id,name')
            ->withCount($this->counts())
            ->latest('id')
            ->paginate(15);
    }

    public function show(Campaign $campaign)
    {
        return $campaign->loadCount($this->counts());
    }

    public function store(Request $request, CreateCampaignAction $action)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $agent = Agent::where('is_active', true)
            ->where('direction', 'outbound')
            ->whereHas('organization', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
            ->findOrFail($data['agent_id']);

        return response()->json(
            $action->execute($data['name'], $agent, $request->file('file')->getRealPath()),
            201
        );
    }

    public function start(Campaign $campaign, StartCampaignAction $action)
    {
        abort_unless($action->execute($campaign), 409, 'Campaign cannot be started.');

        return response()->json(['status' => 'running'], 202);
    }

    private function counts(): array
    {
        return [
            'contacts',
            'contacts as pending_count' => fn ($q) => $q->where('status', 'pending'),
            'contacts as completed_count' => fn ($q) => $q->where('status', 'completed'),
            'contacts as failed_count' => fn ($q) => $q->where('status', 'failed'),
        ];
    }
}