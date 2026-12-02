<?php

namespace App\Actions\Campaigns;

use App\Jobs\CallContactJob;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;

class StartCampaignAction
{
    public function execute(Campaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign) {
            $locked = Campaign::lockForUpdate()->findOrFail($campaign->id);

            // Draft can start, paused can resume
            if (! in_array($locked->status, ['draft', 'paused'], true)) {
                return false;
            }

            $locked->update(['status' => 'running']);

            $locked->contacts()->where('status', 'pending')->pluck('id')
                ->each(fn (int $id) => CallContactJob::dispatch($id)->afterCommit());

            return true;
        });
    }
}