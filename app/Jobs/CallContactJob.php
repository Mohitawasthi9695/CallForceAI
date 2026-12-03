<?php

namespace App\Jobs;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class CallContactJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $contactId) {}

    public function handle(LogAuditEventAction $audit): void
    {
        DB::transaction(function () use ($audit): void {
            $campaignId = CampaignContact::whereKey($this->contactId)->value('campaign_id');
            $campaign = Campaign::lockForUpdate()->find($campaignId);

            if (! $campaign || $campaign->status !== 'running') {
                return;
            }

            $contact = CampaignContact::lockForUpdate()->find($this->contactId);

            if ($contact->status !== 'pending') {
                return; // already processed, never bill twice
            }

            $organization = Organization::lockForUpdate()->find($campaign->organization_id);
            $cost = random_int(20, 200);
            $revenue = (int) round($cost * 1.4);

            if (! $organization?->is_active || ! $campaign->agent?->is_active
                || $organization->wallet_credits < $revenue) {
                $reason = ! $organization?->is_active
                    ? 'organization_inactive'
                    : (! $campaign->agent?->is_active ? 'agent_inactive' : 'insufficient_credits');
                $oldStatus = $campaign->status;
                $campaign->update(['status' => 'paused']);
                $audit->execute('campaign.paused', $campaign, ['status' => $oldStatus], ['status' => 'paused'], [
                    'reason' => $reason,
                ]);

                return;
            }

            $answered = random_int(1, 10) > 1; // simulated: about 90% succeed

            if ($answered) {
                CallTransaction::create([
                    'organization_id' => $organization->id,
                    'agent_id' => $campaign->agent_id,
                    'cost_cents' => $cost,
                    'revenue_cents' => $revenue,
                    'occurred_at' => now(),
                ]);
                $organization->decrement('wallet_credits', $revenue);
            }

            $contact->update(['status' => $answered ? 'completed' : 'failed', 'called_at' => now()]);

            if (! $campaign->contacts()->where('status', 'pending')->exists()) {
                $oldStatus = $campaign->status;
                $campaign->update(['status' => 'completed']);
                $audit->execute('campaign.completed', $campaign, ['status' => $oldStatus], ['status' => 'completed']);
            }
        }, 3);
    }
}
