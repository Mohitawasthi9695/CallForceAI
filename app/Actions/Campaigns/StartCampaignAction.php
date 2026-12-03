<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Jobs\CallContactJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class StartCampaignAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(Campaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign) {
            $locked = Campaign::lockForUpdate()->findOrFail($campaign->id);

            // Draft can start, paused can resume
            if (! in_array($locked->status, ['draft', 'paused'], true)) {
                return false;
            }

            $organization = Organization::query()->lockForUpdate()->findOrFail($locked->organization_id);
            $agent = Agent::withTrashed()->lockForUpdate()->findOrFail($locked->agent_id);

            if (! $organization->is_active || ! $agent->is_active) {
                return false;
            }

            $agentHasActiveCampaign = Campaign::query()
                ->where('agent_id', $locked->agent_id)
                ->where('status', 'running')
                ->where('id', '!=', $locked->id)
                ->exists();

            $hasNumbersInAnotherActiveCampaign = CampaignContact::query()
                ->whereIn('phone', $locked->contacts()->select('phone'))
                ->where('campaign_id', '!=', $locked->id)
                ->whereHas('campaign', fn ($query) => $query
                    ->where('organization_id', $locked->organization_id)
                    ->where('status', 'running'))
                ->exists();

            if ($agentHasActiveCampaign || $hasNumbersInAnotherActiveCampaign) {
                return false;
            }

            $oldStatus = $locked->status;
            $locked->update(['status' => 'running']);
            $this->audit->execute('campaign.started', $locked, ['status' => $oldStatus], ['status' => 'running']);

            $locked->contacts()->where('status', 'pending')->pluck('id')
                ->each(fn (int $id) => CallContactJob::dispatch($id)->afterCommit());

            return true;
        });
    }
}
