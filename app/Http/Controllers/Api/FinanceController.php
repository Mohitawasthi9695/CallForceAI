<?php

namespace App\Http\Controllers\Api;

use App\Actions\Finance\GetFinanceReportAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request, GetFinanceReportAction $action): JsonResponse
    {
        return response()->json($action->execute($this->filters($request)));
    }

    public function export(Request $request, GetFinanceReportAction $action): StreamedResponse
    {
        $filters = $this->filters($request);
        $report = $action->execute($filters);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Organization', 'Calls', 'Revenue', 'Cost', 'Profit'], ',', '"', '');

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
                ], ',', '"', '');
            }

            fclose($out);
        }, "finance_{$filters['from']}_{$filters['to']}.csv", ['Content-Type' => 'text/csv']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'organization_id' => ['nullable', 'integer'],
            'loss_only' => ['nullable', 'boolean'],
        ]);
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}