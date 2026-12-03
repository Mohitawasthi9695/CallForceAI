<?php

namespace App\Enums;

enum Permission: string
{
    case DashboardView = 'dashboard.view';
    case OrganizationsView = 'organizations.view';
    case OrganizationsManage = 'organizations.manage';
    case AgentsManage = 'agents.manage';
    case PackagesManage = 'packages.manage';
    case PaymentsManage = 'payments.manage';
    case FinanceView = 'finance.view';
    case CampaignsManage = 'campaigns.manage';
    case AuditLogsView = 'audit-logs.view';
    case PaymentSettingsManage = 'payment-settings.manage';
}
