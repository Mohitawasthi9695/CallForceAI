<?php

namespace App\Actions\Finance;

use App\Models\CallTransaction;
use Illuminate\Support\Carbon;

class GetFinanceReportAction
{
    public function execute(array $filters): array
    {
        $rows = CallTransaction::query()
            ->join('organizations as o', 'o.id', '=', 'call_transactions.organization_id')
            ->whereBetween('occurred_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ])
            ->when($filters['organization_id'] ?? null, fn ($q, $id) => $q->where('o.id', $id))
            ->when($filters['loss_only'] ?? false, fn ($q) => $q
                ->havingRaw('SUM(revenue_cents) < SUM(cost_cents)'))
            ->groupBy('o.id', 'o.name')
            ->selectRaw('o.id as organization_id, o.name as organization, COUNT(*) as calls,
                SUM(revenue_cents) as revenue_cents, SUM(cost_cents) as cost_cents')
            ->orderBy('o.name')
            ->orderBy('o.id')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'organization_id' => (int) $row->organization_id,
                'organization' => $row->organization,
                'calls' => (int) $row->calls,
                'revenue_cents' => (int) $row->revenue_cents,
                'cost_cents' => (int) $row->cost_cents,
                'profit_cents' => (int) $row->revenue_cents - (int) $row->cost_cents,
            ]);

        return [
            'totals' => [
                'calls' => $rows->sum('calls'),
                'revenue_cents' => $rows->sum('revenue_cents'),
                'cost_cents' => $rows->sum('cost_cents'),
                'profit_cents' => $rows->sum('profit_cents'),
            ],
            'rows' => $rows->all(),
        ];
    }
}
