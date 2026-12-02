<?php

namespace App\Actions\Organizations;

use App\Models\CallTransaction;
use App\Models\Organization;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListOrganizationsAction
{
    public function execute(array $filters, bool $includeFinance): LengthAwarePaginator
    {
        return Organization::query()
            ->withCount('agents')
            ->when($includeFinance, fn ($q) => $q
                ->withSum('callTransactions as revenue_cents', 'revenue_cents')
                ->withSum('callTransactions as cost_cents', 'cost_cents'))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q
                ->where('is_active', $status === 'active'))
            ->when($filters['loss_only'] ?? false, fn ($q) => $q->whereIn('id', CallTransaction::query()
                ->select('organization_id')
                ->groupBy('organization_id')
                ->havingRaw('SUM(revenue_cents) < SUM(cost_cents)')))
            ->latest()
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);
    }
}
