<?php

namespace App\Jobs;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CallContactJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 60;

    /** @var array<int, int> */
    public array $backoff = [1, 5, 15];

    public function __construct(public int $contactId) {}

    public function handle(LogAuditEventAction $audit): void
    {
        $campaignId = CampaignContact::query()->whereKey($this->contactId)->value('campaign_id');
        $organizationId = Campaign::query()->whereKey($campaignId)->value('organization_id');

        if (! $organizationId) {
            return;
        }

        $lock = null;
        $limit = max(1, (int) config('calls.organization_concurrency', 3));

        for ($slot = 0; $slot < $limit; $slot++) {
            $candidate = Cache::lock("callforce:organization:{$organizationId}:call-slot:{$slot}", 120);

            if ($candidate->get()) {
                $lock = $candidate;

                break;
            }
        }

        if (! $lock) {
            $this->release(1);

            return;
        }

        try {
            $this->processContact($audit);
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            $contact = CampaignContact::query()->lockForUpdate()->find($this->contactId);

            if (! $contact || in_array($contact->status, ['ended', 'declined', 'cancelled'], true)) {
                return;
            }

            $campaign = Campaign::query()->lockForUpdate()->find($contact->campaign_id);

            if (! $campaign || $campaign->status !== 'running') {
                return;
            }

            $contact->update(['status' => 'failed', 'failure_reason' => 'queue_attempts_exhausted']);
            $this->completeCampaignIfFinished($campaign);
        });
    }

    private function processContact(LogAuditEventAction $audit): void
    {
        DB::transaction(function () use ($audit): void {
            $contact = CampaignContact::query()->lockForUpdate()->find($this->contactId);

            if (! $contact || $contact->status !== 'pending') {
                return;
            }

            $campaign = Campaign::query()->lockForUpdate()->find($contact->campaign_id);

            if (! $campaign || $campaign->status !== 'running') {
                return;
            }

            $organization = Organization::query()->lockForUpdate()->find($campaign->organization_id);
            $agent = $campaign->agent;

            if (! $organization?->is_active || ! $agent?->is_active) {
                $reason = ! $organization?->is_active ? 'organization_inactive' : 'agent_inactive';
                $campaign->update(['status' => 'paused']);
                $audit->execute('campaign.paused', $campaign, ['status' => 'running'], ['status' => 'paused'], ['reason' => $reason]);

                return;
            }

            $outcome = random_int(1, 100);
            $cost = random_int(20, 200);
            $revenue = (int) round($cost * 1.4);

            if ($outcome <= 55 && $organization->wallet_credits < $revenue) {
                $campaign->update(['status' => 'paused']);
                $audit->execute('campaign.paused', $campaign, ['status' => 'running'], ['status' => 'paused'], ['reason' => 'insufficient_credits']);

                return;
            }

            $attempts = $contact->attempts + 1;
            $contact->update([
                'status' => 'dialing',
                'attempts' => $attempts,
                'called_at' => $contact->called_at ?? now(),
                'failure_reason' => null,
            ]);
            $contact->update(['status' => 'in_progress']);

            $status = match (true) {
                $outcome <= 55 => 'ended',
                $outcome <= 70 => 'declined',
                $outcome <= 85 => 'unanswered',
                default => 'failed',
            };
            $duration = $status === 'ended' ? random_int(15, 300) : 0;
            $retryable = in_array($status, ['failed', 'unanswered'], true)
                && $attempts < (int) config('calls.campaign_contact_attempts', 3);

            if ($retryable) {
                $contact->update([
                    'status' => 'pending',
                    'duration_seconds' => $contact->duration_seconds + $duration,
                    'failure_reason' => $status,
                ]);
                CallContactJob::dispatch($contact->id)->delay(now()->addSeconds(2))->afterCommit();

                return;
            }

            $contact->update([
                'status' => $status,
                'duration_seconds' => $contact->duration_seconds + $duration,
                'failure_reason' => in_array($status, ['failed', 'unanswered'], true) ? $status : null,
            ]);

            if ($status === 'ended') {
                CallTransaction::create([
                    'organization_id' => $organization->id,
                    'agent_id' => $campaign->agent_id,
                    'cost_cents' => $cost,
                    'revenue_cents' => $revenue,
                    'occurred_at' => now(),
                ]);
                $organization->decrement('wallet_credits', $revenue);
            }

            $this->completeCampaignIfFinished($campaign, $audit);
        }, 3);
    }

    private function completeCampaignIfFinished(Campaign $campaign, ?LogAuditEventAction $audit = null): void
    {
        $hasContactsRemaining = $campaign->contacts()
            ->whereIn('status', ['pending', 'dialing', 'in_progress'])
            ->exists();

        if (! $hasContactsRemaining && $campaign->status === 'running') {
            $campaign->update(['status' => 'completed']);
            $audit?->execute('campaign.completed', $campaign, ['status' => 'running'], ['status' => 'completed']);
        }
    }
}
