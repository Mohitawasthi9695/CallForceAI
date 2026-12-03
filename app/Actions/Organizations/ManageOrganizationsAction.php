<?php

namespace App\Actions\Organizations;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class ManageOrganizationsAction
{
    public function __construct(private LogAuditEventAction $audit) {}

    public function delete(Organization $organization): void
    {
        DB::transaction(function () use ($organization): void {
            $oldValues = $organization->only(['name', 'is_active']);
            $organization->delete();
            $this->audit->execute('organization.deleted', $organization, oldValues: $oldValues);
        });
    }

    /** @param array<int, int> $organizationIds */
    public function bulk(array $organizationIds, string $operation): int
    {
        return DB::transaction(function () use ($organizationIds, $operation): int {
            $organizations = Organization::query()
                ->whereIn('id', $organizationIds)
                ->lockForUpdate()
                ->get();

            foreach ($organizations as $organization) {
                if ($operation === 'delete') {
                    $oldValues = $organization->only(['name', 'is_active']);
                    $organization->delete();
                    $this->audit->execute('organization.deleted', $organization, oldValues: $oldValues);

                    continue;
                }

                $isActive = $operation === 'activate';

                if ($organization->is_active !== $isActive) {
                    $oldValue = $organization->is_active;
                    $organization->update(['is_active' => $isActive]);
                    $this->audit->execute(
                        $isActive ? 'organization.activated' : 'organization.deactivated',
                        $organization,
                        oldValues: ['is_active' => $oldValue],
                        newValues: ['is_active' => $isActive],
                    );
                }
            }

            return $organizations->count();
        });
    }
}
