<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Campaign;
use Illuminate\Database\Seeder;

class CampaignSeeder extends Seeder
{
    public function run(): void
    {
        $agents = Agent::where('direction', 'outbound')
            ->where('is_active', true)
            ->whereHas('organization', fn ($q) => $q
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->where('wallet_credits', '>=', 3000))
            ->limit(3)
            ->get();

        foreach ($agents as $index => $agent) {
            $campaign = Campaign::create([
                'organization_id' => $agent->organization_id,
                'agent_id' => $agent->id,
                'name' => 'Sample Campaign '.($index + 1),
            ]);

            $campaign->contacts()->createMany(
                collect(range(1, 10))->map(fn (int $i) => [
                    'name' => fake()->name(),
                    'phone' => sprintf('+9198000%02d%03d', $index, $i),
                ])->all()
            );
        }
    }
}