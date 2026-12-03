<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Jobs\CallContactJob;
use App\Models\Campaign;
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

            $oldStatus = $locked->status;
            $locked->update(['status' => 'running']);
            $this->audit->execute('campaign.started', $locked, ['status' => $oldStatus], ['status' => 'running']);

            $locked->contacts()->where('status', 'pending')->pluck('id')
                ->each(fn (int $id) => CallContactJob::dispatch($id)->afterCommit());

            return true;
        });
    }
}
