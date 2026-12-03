<?php

namespace App\Http\Controllers\Api;

use App\Actions\Campaigns\CreateCampaignAction;
use App\Actions\Campaigns\PauseCampaignAction;
use App\Actions\Campaigns\StartCampaignAction;
use App\Actions\Campaigns\StopCampaignAction;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['nullable', 'integer'],
            'agent_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'running', 'paused', 'stopped', 'completed'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $campaigns = Campaign::query()
            ->with(['organization:id,name', 'agent:id,name'])
            ->withCount($this->counts())
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('name', "%{$search}%"))
            ->when($filters['organization_id'] ?? null, fn ($query, $id) => $query->where('organization_id', $id))
            ->when($filters['agent_id'] ?? null, fn ($query, $id) => $query->where('agent_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($campaigns);
    }

    public function show(Campaign $campaign): JsonResponse
    {
        return response()->json($campaign->load(['organization:id,name', 'agent:id,name'])->loadCount($this->counts()));
    }

    public function contacts(Request $request, Campaign $campaign): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'dialing', 'in_progress', 'ended', 'declined', 'unanswered', 'failed', 'cancelled'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $contacts = $campaign->contacts()
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json($contacts);
    }

    public function store(Request $request, CreateCampaignAction $action): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'agent_id' => ['required', 'integer'],
            'outbound_number' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,txt,xlsx', 'max:10240'],
        ]);

        $agent = Agent::query()
            ->where('is_active', true)
            ->where('direction', 'outbound')
            ->whereHas('organization', fn ($query) => $query->where('is_active', true))
            ->findOrFail($data['agent_id']);

        $campaign = $action->execute($data['name'], $agent, $data['outbound_number'], $data['file']);

        return response()->json($campaign->loadCount($this->counts()), 201);
    }

    public function start(Campaign $campaign, StartCampaignAction $action): JsonResponse
    {
        abort_unless($action->execute($campaign), 409, 'Campaign cannot be started. Check its agent, organization, and active campaign conflicts.');

        return response()->json(['status' => 'running'], 202);
    }

    public function pause(Campaign $campaign, PauseCampaignAction $action): JsonResponse
    {
        abort_unless($action->execute($campaign), 409, 'Only a running campaign can be paused.');

        return response()->json(['status' => 'paused']);
    }

    public function stop(Campaign $campaign, StopCampaignAction $action): JsonResponse
    {
        abort_unless($action->execute($campaign), 409, 'This campaign has already finished.');

        return response()->json(['status' => 'stopped']);
    }

    public function export(Campaign $campaign): StreamedResponse
    {
        return response()->streamDownload(function () use ($campaign): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Name', 'Phone', 'Context', 'Status', 'Attempts', 'Duration seconds', 'Failure reason', 'Custom fields'], ',', '"', '');

            $campaign->contacts()->orderBy('id')->chunkById(1000, function ($contacts) use ($output): void {
                foreach ($contacts as $contact) {
                    $name = (string) $contact->name;
                    $context = (string) $contact->context;
                    $reason = (string) $contact->failure_reason;

                    fputcsv($output, [
                        $this->safeCsvValue($name),
                        $this->safeCsvValue($contact->phone),
                        $this->safeCsvValue($context),
                        $contact->status,
                        $contact->attempts,
                        $contact->duration_seconds,
                        $this->safeCsvValue($reason),
                        json_encode($contact->custom_fields ?? [], JSON_UNESCAPED_UNICODE),
                    ], ',', '"', '');
                }
            });

            fclose($output);
        }, "campaign_{$campaign->id}_report.csv", ['Content-Type' => 'text/csv']);
    }

    private function counts(): array
    {
        return [
            'contacts',
            'contacts as pending_count' => fn ($query) => $query->where('status', 'pending'),
            'contacts as dialing_count' => fn ($query) => $query->where('status', 'dialing'),
            'contacts as in_progress_count' => fn ($query) => $query->where('status', 'in_progress'),
            'contacts as ended_count' => fn ($query) => $query->where('status', 'ended'),
            'contacts as declined_count' => fn ($query) => $query->where('status', 'declined'),
            'contacts as unanswered_count' => fn ($query) => $query->where('status', 'unanswered'),
            'contacts as failed_count' => fn ($query) => $query->where('status', 'failed'),
            'contacts as cancelled_count' => fn ($query) => $query->where('status', 'cancelled'),
        ];
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
