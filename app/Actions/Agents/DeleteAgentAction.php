<?php

namespace App\Actions\Agents;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Agent;
use Illuminate\Support\Facades\DB;

class DeleteAgentAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(Agent $agent): void
    {
        DB::transaction(function () use ($agent): void {
            $oldValues = $agent->only(['name', 'organization_id', 'voice', 'languages', 'direction', 'call_type', 'is_active', 'call_transfer_enabled']);

            // Free the unique number so another agent can use it
            $agent->update(['phone_number' => null, 'is_active' => false]);
            $agent->delete();

            $this->audit->execute('agent.deleted', $agent, $oldValues);
        });
    }
}
