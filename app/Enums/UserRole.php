<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Finance = 'finance';
    case Support = 'support';

    /** @return array<int, Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::Finance => [
                Permission::DashboardView,
                Permission::OrganizationsView,
                Permission::PackagesManage,
                Permission::PaymentsManage,
                Permission::FinanceView,
            ],
            self::Support => [
                Permission::DashboardView,
                Permission::OrganizationsView,
                Permission::OrganizationsManage,
                Permission::AgentsManage,
                Permission::CampaignsManage,
            ],
        };
    }
}
