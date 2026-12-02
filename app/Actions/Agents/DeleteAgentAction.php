<?php

namespace App\Actions\Agents;

use App\Models\Agent;
use Illuminate\Support\Facades\DB;

class DeleteAgentAction
{
    public function execute(Agent $agent): void
    {
        DB::transaction(function () use ($agent) {
            // Free the unique number so another agent can use it
            $agent->update(['phone_number' => null, 'is_active' => false]);
            $agent->delete();
        });
    }
}