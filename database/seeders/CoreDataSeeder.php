<?php

namespace Database\Seeders;

use App\Enums\PurchaseStatus;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class CoreDataSeeder extends Seeder
{
    public function run(): void
    {
        $packages = collect([
            ['name' => 'Starter', 'price_cents' => 10000, 'credits' => 10000],
            ['name' => 'Growth', 'price_cents' => 45000, 'credits' => 50000],
            ['name' => 'Scale', 'price_cents' => 80000, 'credits' => 100000],
        ])->map(fn (array $data) => Package::create($data));

        $organizations = Organization::factory()->count(60)->create();

        $agents = Agent::factory()
            ->count(200)
            ->sequence(fn (Sequence $s) => [
                'organization_id' => $organizations[$s->index % 60]->id,
            ])
            ->create();

        // Every 8th organization runs at a loss, to test the loss-only filter
        $lossMaking = $organizations->nth(8)->pluck('id')->flip();

        $from = now()->subMonths(11)->startOfMonth()->timestamp;
        $to = now()->timestamp;
        $spent = [];
        $rows = [];

        for ($i = 0; $i < 20000; $i++) {
            $agent = $agents->random();
            $cost = random_int(20, 200);
            $factor = $lossMaking->has($agent->organization_id) ? 0.8 : 1.4;
            $revenue = (int) round($cost * $factor);
            $at = Carbon::createFromTimestamp(random_int($from, $to))->format('Y-m-d H:i:s');

            $rows[] = [
                'organization_id' => $agent->organization_id,
                'agent_id' => $agent->id,
                'cost_cents' => $cost,
                'revenue_cents' => $revenue,
                'occurred_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ];

            $spent[$agent->organization_id] = ($spent[$agent->organization_id] ?? 0) + $revenue;
        }

        // Bulk insert: much faster than 20,000 model creates
        foreach (array_chunk($rows, 1000) as $chunk) {
            CallTransaction::insert($chunk);
        }

        foreach ($organizations as $organization) {
            $used = $spent[$organization->id] ?? 0;
            $bought = 0;

            do {
                $package = $packages->random();
                $paidAt = now()->subDays(random_int(1, 330));

                PackagePurchase::create([
                    'organization_id' => $organization->id,
                    'package_id' => $package->id,
                    'price_cents' => $package->price_cents,
                    'credits' => $package->credits,
                    'status' => PurchaseStatus::Paid,
                    'paid_at' => $paidAt,
                ]);

                $bought += $package->credits;
            } while ($bought < $used);

            $organization->forceFill(['wallet_credits' => $bought - $used])->save();
        }
    }
}