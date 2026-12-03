<?php

namespace App\Actions\Finance;

use App\Models\CallTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class GetFinanceReportAction
{
    public function execute(array $filters): array
    {
        $baseQuery = $this->ledgerQuery($filters);
        $rows = (clone $baseQuery)
            ->join('organizations as o', 'o.id', '=', 'call_transactions.organization_id')
            ->when($filters['loss_only'] ?? false, fn ($q) => $q
                ->havingRaw('SUM(revenue_cents) < SUM(cost_cents)'))
            ->when($filters['profit_only'] ?? false, fn ($q) => $q
                ->havingRaw('SUM(revenue_cents) >= SUM(cost_cents)'))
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
                'margin_percent' => (int) $row->revenue_cents > 0
                    ? round(((int) $row->revenue_cents - (int) $row->cost_cents) / (int) $row->revenue_cents * 100, 2)
                    : null,
            ]);

        $ledger = $baseQuery
            ->with(['organization:id,name', 'agent:id,name'])
            ->when($filters['loss_only'] ?? false, fn (Builder $query) => $query->whereColumn('revenue_cents', '<', 'cost_cents'))
            ->when($filters['profit_only'] ?? false, fn (Builder $query) => $query->whereColumn('revenue_cents', '>=', 'cost_cents'))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25, ['*'], 'ledger_page', $filters['ledger_page'] ?? 1)
            ->through(fn (CallTransaction $transaction) => [
                'id' => $transaction->id,
                'organization_id' => $transaction->organization_id,
                'organization' => $transaction->organization?->name,
                'agent_id' => $transaction->agent_id,
                'agent' => $transaction->agent?->name,
                'calls' => 1,
                'cost_cents' => $transaction->cost_cents,
                'revenue_cents' => $transaction->revenue_cents,
                'profit_cents' => $transaction->revenue_cents - $transaction->cost_cents,
                'occurred_at' => $transaction->occurred_at,
            ]);

        return [
            'totals' => [
                'calls' => $rows->sum('calls'),
                'revenue_cents' => $rows->sum('revenue_cents'),
                'cost_cents' => $rows->sum('cost_cents'),
                'profit_cents' => $rows->sum('profit_cents'),
            ],
            'rows' => $rows->all(),
            'ledger' => $ledger,
        ];
    }

    /** @param array<string, mixed> $filters */
    public function ledgerQuery(array $filters): Builder
    {
        return CallTransaction::query()
            ->whereBetween('occurred_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ])
            ->when($filters['organization_id'] ?? null, fn (Builder $query, $id) => $query->where('organization_id', $id))
            ->when($filters['agent_id'] ?? null, fn (Builder $query, $id) => $query->where('agent_id', $id));
    }
}
