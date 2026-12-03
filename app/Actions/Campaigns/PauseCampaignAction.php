<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;

class PauseCampaignAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(Campaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign): bool {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($locked->status !== 'running') {
                return false;
            }

            $locked->update(['status' => 'paused']);
            $this->audit->execute('campaign.paused', $locked, ['status' => 'running'], ['status' => 'paused'], ['reason' => 'manual']);

            return true;
        });
    }
}
