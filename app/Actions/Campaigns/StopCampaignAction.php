<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;

class StopCampaignAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(Campaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign): bool {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if (in_array($locked->status, ['completed', 'stopped'], true)) {
                return false;
            }

            $oldStatus = $locked->status;
            $locked->contacts()->whereIn('status', ['pending', 'dialing', 'in_progress'])
                ->update(['status' => 'cancelled']);
            $locked->update(['status' => 'stopped']);
            $this->audit->execute('campaign.stopped', $locked, ['status' => $oldStatus], ['status' => 'stopped']);

            return true;
        });
    }
}
