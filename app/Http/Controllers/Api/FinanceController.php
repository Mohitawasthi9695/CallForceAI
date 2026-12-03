<?php

namespace App\Http\Controllers\Api;

use App\Actions\Finance\GetFinanceReportAction;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request, GetFinanceReportAction $action): JsonResponse
    {
        return response()->json($action->execute($this->filters($request)));
    }

    public function agents(): JsonResponse
    {
        return response()->json(Agent::withTrashed()
            ->whereHas('callTransactions')
            ->with('organization:id,name')
            ->orderBy('name')
            ->get(['id', 'organization_id', 'name']));
    }

    public function export(Request $request, GetFinanceReportAction $action): StreamedResponse
    {
        $filters = $this->filters($request);
        $report = $action->execute($filters);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Organization', 'Calls', 'Revenue', 'Cost', 'Profit', 'Margin percent'], ',', '"', '');

            foreach ($report['rows'] as $row) {
                // Stop spreadsheet apps from running a name as a formula
                $name = preg_match('/^[=+\-@\t\r]/', $row['organization'])
                    ? "'".$row['organization']
                    : $row['organization'];

                fputcsv($out, [
                    $name,
                    $row['calls'],
                    $this->money($row['revenue_cents']),
                    $this->money($row['cost_cents']),
                    $this->money($row['profit_cents']),
                    $row['margin_percent'] === null ? '' : $row['margin_percent'],
                ], ',', '"', '');
            }

            fclose($out);
        }, "finance_{$filters['from']}_{$filters['to']}.csv", ['Content-Type' => 'text/csv']);
    }

    public function exportLedger(Request $request, GetFinanceReportAction $action): StreamedResponse
    {
        $filters = $this->filters($request);

        return response()->streamDownload(function () use ($action, $filters): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Organization', 'Agent', 'Cost', 'Revenue', 'Profit / loss'], ',', '"', '');

            $action->ledgerQuery($filters)
                ->with(['organization:id,name', 'agent:id,name'])
                ->chunkById(1000, function ($transactions) use ($out): void {
                    foreach ($transactions as $transaction) {
                        $organization = $transaction->organization?->name ?? '';
                        $agent = $transaction->agent?->name ?? '';
                        $profit = $transaction->revenue_cents - $transaction->cost_cents;

                        fputcsv($out, [
                            $transaction->occurred_at?->toDateTimeString(),
                            $this->safeCsvValue($organization),
                            $this->safeCsvValue($agent),
                            $this->money($transaction->cost_cents),
                            $this->money($transaction->revenue_cents),
                            $this->money($profit),
                        ], ',', '"', '');
                    }
                });

            fclose($out);
        }, "call_ledger_{$filters['from']}_{$filters['to']}.csv", ['Content-Type' => 'text/csv']);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'organization_id' => ['nullable', 'integer'],
            'agent_id' => ['nullable', 'integer'],
            'loss_only' => ['nullable', 'boolean'],
            'profit_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'ledger_page' => ['nullable', 'integer', 'min:1'],
        ]);

        if (($filters['loss_only'] ?? false) && ($filters['profit_only'] ?? false)) {
            throw ValidationException::withMessages(['profit_only' => 'Choose either profit-making or loss-making results.']);
        }

        return $filters;
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
