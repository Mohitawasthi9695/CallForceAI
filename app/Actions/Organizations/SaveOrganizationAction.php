<?php

namespace App\Actions\Organizations;

use App\Models\Organization;

class SaveOrganizationAction
{
    public function execute(array $data, ?Organization $organization = null): Organization
    {
        $organization ??= new Organization();
        $organization->fill($data)->save();

        return $organization->refresh(); 
    }
}