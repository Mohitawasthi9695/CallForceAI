<?php

namespace App\Actions\Organizations;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class SaveOrganizationAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(array $data, ?Organization $organization = null): Organization
    {
        $isCreating = $organization === null;
        $organization ??= new Organization;
        $auditedFields = ['name', 'is_active', 'sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled'];

        return DB::transaction(function () use ($data, $organization, $isCreating, $auditedFields): Organization {
            $oldValues = $organization->exists ? $organization->only($auditedFields) : [];
            $organization->fill($data);
            $contactDetailsChanged = $organization->isDirty(['email', 'phone']);
            $organization->save();
            $organization->refresh();

            if ($isCreating) {
                $this->audit->execute(
                    'organization.created',
                    $organization,
                    newValues: $organization->only($auditedFields),
                );

                return $organization;
            }

            $changedOldValues = [];
            $changedNewValues = [];

            foreach (array_intersect($auditedFields, array_keys($data)) as $field) {
                $newValue = $organization->getAttribute($field);

                if ($oldValues[$field] !== $newValue) {
                    $changedOldValues[$field] = $oldValues[$field];
                    $changedNewValues[$field] = $newValue;
                }
            }

            if ($changedNewValues !== [] || $contactDetailsChanged) {
                $this->audit->execute(
                    'organization.updated',
                    $organization,
                    $changedOldValues,
                    $changedNewValues,
                    $contactDetailsChanged ? ['contact_details_changed' => true] : [],
                );
            }

            return $organization;
        });
    }
}
