<?php

namespace App\Actions\Organizations;

use App\Models\CallTransaction;
use App\Models\Organization;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListOrganizationsAction
{
    public function execute(array $filters, bool $includeFinance): LengthAwarePaginator
    {
        return $this->query($filters, $includeFinance)
            ->paginate($filters['per_page'] ?? 15);
    }

    /** @param array<string, mixed> $filters */
    public function query(array $filters, bool $includeFinance): Builder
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
            ->when($filters['created_from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when(array_key_exists('sms_enabled', $filters), fn ($q) => $q->where('sms_enabled', $filters['sms_enabled']))
            ->when(array_key_exists('call_transfer_enabled', $filters), fn ($q) => $q->where('call_transfer_enabled', $filters['call_transfer_enabled']))
            ->when(array_key_exists('caller_memory_enabled', $filters), fn ($q) => $q->where('caller_memory_enabled', $filters['caller_memory_enabled']))
            ->when($filters['loss_only'] ?? false, fn ($q) => $q->whereIn('id', CallTransaction::query()
                ->select('organization_id')
                ->groupBy('organization_id')
                ->havingRaw('SUM(revenue_cents) < SUM(cost_cents)')))
            ->when($filters['profit_only'] ?? false, fn ($q) => $q->whereIn('id', CallTransaction::query()
                ->select('organization_id')
                ->groupBy('organization_id')
                ->havingRaw('SUM(revenue_cents) >= SUM(cost_cents)')))
            ->latest()
            ->orderByDesc('id');
    }
}
