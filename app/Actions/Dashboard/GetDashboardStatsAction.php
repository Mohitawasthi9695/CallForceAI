<?php

namespace App\Actions\Dashboard;

use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;

class GetDashboardStatsAction
{
    public function execute(bool $includeFinance): array
    {
        $month = CallTransaction::query()->whereBetween('occurred_at', [now()->startOfMonth(), now()])
            ->selectRaw('COUNT(*) as calls, COALESCE(SUM(revenue_cents), 0) as revenue, COALESCE(SUM(cost_cents), 0) as cost')
            ->toBase()
            ->first();

        $stats = [
            'organizations' => [
                'total' => Organization::count(),
                'active' => Organization::where('is_active', true)->count(),
                'inactive' => Organization::where('is_active', false)->count(),
            ],
            'agents' => [
                'total' => Agent::count(),
                'active' => Agent::where('is_active', true)->count(),
                'inactive' => Agent::where('is_active', false)->count(),
            ],
            'calls_this_month' => (int) $month->calls,
        ];

        if ($includeFinance) {
            $stats['finance'] = [
                'revenue_cents' => (int) $month->revenue,
                'cost_cents' => (int) $month->cost,
                'profit_cents' => (int) $month->revenue - (int) $month->cost,
            ];
            $stats['monthly_chart'] = $this->monthlyChart();
        }

        return $stats;
    }

    private function monthlyChart(): array
    {
        $start = now()->startOfMonth()->subMonths(11);

        $rows = CallTransaction::query()
            ->whereBetween('occurred_at', [$start, now()])
            ->selectRaw("DATE_FORMAT(occurred_at, '%Y-%m') as month, SUM(revenue_cents) as revenue, SUM(cost_cents) as cost")
            ->groupByRaw("DATE_FORMAT(occurred_at, '%Y-%m')")
            ->toBase()
            ->get()
            ->keyBy('month');

        return collect(range(0, 11))->map(function (int $i) use ($start, $rows) {
            $key = $start->copy()->addMonths($i)->format('Y-m');

            return [
                'month' => $key,
                'revenue_cents' => (int) ($rows[$key]->revenue ?? 0),
                'cost_cents' => (int) ($rows[$key]->cost ?? 0),
            ];
        })->all();
    }
}
