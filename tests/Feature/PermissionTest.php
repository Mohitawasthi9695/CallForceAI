<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = '/api/finance/report?from=2026-01-01&to=2026-12-31';

    public function test_guest_is_rejected(): void
    {
        $this->getJson(self::REPORT)->assertUnauthorized();
    }

    public function test_support_cannot_see_finance_data(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Support]));

        $this->getJson(self::REPORT)->assertForbidden();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonMissingPath('finance');
    }

    public function test_finance_can_report_but_not_manage_agents(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

        $this->getJson(self::REPORT)->assertOk();
        $this->getJson('/api/agents')->assertForbidden();
    }
}