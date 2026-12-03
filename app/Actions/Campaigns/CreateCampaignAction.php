<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Agent;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateCampaignAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(string $name, Agent $agent, string $csvPath): Campaign
    {
        $contacts = $this->parse($csvPath);

        if ($contacts === []) {
            throw ValidationException::withMessages(['file' => 'No valid contacts. Use columns: name,phone']);
        }

        return DB::transaction(function () use ($name, $agent, $contacts): Campaign {
            $campaign = Campaign::create([
                'name' => $name,
                'agent_id' => $agent->id,
                'organization_id' => $agent->organization_id,
            ]);

            foreach (array_chunk($contacts, 500) as $chunk) {
                $campaign->contacts()->createMany($chunk);
            }

            $campaign->refresh()->loadCount('contacts');

            $this->audit->execute('campaign.created', $campaign, newValues: [
                'name' => $campaign->name,
                'organization_id' => $campaign->organization_id,
                'agent_id' => $campaign->agent_id,
                'contacts_count' => $campaign->contacts_count,
            ]);

            return $campaign;
        });
    }

    private function parse(string $path): array
    {
        $file = fopen($path, 'r');
        fgetcsv($file, null, ',', '"', ''); // skip header
        $contacts = [];

        while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
            $phone = trim($row[1] ?? '');

            if (preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
                // Keyed by phone, so duplicates collapse
                $contacts[$phone] = ['name' => trim($row[0] ?? '') ?: null, 'phone' => $phone];
            }
        }

        fclose($file);

        return array_values($contacts);
    }
}
