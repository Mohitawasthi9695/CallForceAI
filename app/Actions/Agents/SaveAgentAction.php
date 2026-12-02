<?php

namespace App\Actions\Agents;

use App\Models\Agent;

class SaveAgentAction
{
    public function execute(array $data, ?Agent $agent = null): Agent
    {
        $agent ??= new Agent();
        $agent->fill($data);

        if (! $agent->call_transfer_enabled) {
            $agent->transfer_number = null;
        }

        $agent->save();

        return $agent->refresh();
    }
}