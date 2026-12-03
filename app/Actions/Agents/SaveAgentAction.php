<?php

namespace App\Actions\Agents;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Agent;
use Illuminate\Support\Facades\DB;

class SaveAgentAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(array $data, ?Agent $agent = null): Agent
    {
        $isCreating = $agent === null;
        $agent ??= new Agent;
        $auditedFields = ['name', 'organization_id', 'voice', 'languages', 'direction', 'call_type', 'is_active', 'call_transfer_enabled'];

        return DB::transaction(function () use ($data, $agent, $isCreating, $auditedFields): Agent {
            $oldValues = $agent->exists ? $agent->only($auditedFields) : [];
            $agent->fill($data);

            if (! $agent->call_transfer_enabled) {
                $agent->transfer_number = null;
            }

            $contactDetailsChanged = $agent->isDirty(['phone_number', 'transfer_number']);
            $agent->save();
            $agent->refresh();

            if ($isCreating) {
                $this->audit->execute(
                    'agent.created',
                    $agent,
                    newValues: $agent->only($auditedFields),
                );

                return $agent;
            }

            $changedOldValues = [];
            $changedNewValues = [];

            foreach ($auditedFields as $field) {
                $newValue = $agent->getAttribute($field);

                if ($oldValues[$field] !== $newValue) {
                    $changedOldValues[$field] = $oldValues[$field];
                    $changedNewValues[$field] = $newValue;
                }
            }

            if ($changedNewValues !== [] || $contactDetailsChanged) {
                $this->audit->execute(
                    'agent.updated',
                    $agent,
                    $changedOldValues,
                    $changedNewValues,
                    $contactDetailsChanged ? ['contact_details_changed' => true] : [],
                );
            }

            return $agent;
        });
    }
}
