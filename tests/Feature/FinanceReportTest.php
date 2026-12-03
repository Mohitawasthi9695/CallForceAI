<?php

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns per-call ledger pages and organization totals with margin percentages', function () {
    $organization = Organization::factory()->create(['name' => 'Alpha']);
    $agent = Agent::factory()->for($organization)->create(['name' => 'Alpha agent']);
    $lossOrganization = Organization::factory()->create(['name' => 'Beta']);
    $lossAgent = Agent::factory()->for($lossOrganization)->create(['name' => 'Beta agent']);
    $occurredAt = now()->setTime(10, 0);

    CallTransaction::create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'cost_cents' => 50, 'revenue_cents' => 100, 'occurred_at' => $occurredAt]);
    CallTransaction::create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'cost_cents' => 75, 'revenue_cents' => 50, 'occurred_at' => $occurredAt->copy()->addMinute()]);
    CallTransaction::create(['organization_id' => $lossOrganization->id, 'agent_id' => $lossAgent->id, 'cost_cents' => 60, 'revenue_cents' => 40, 'occurred_at' => $occurredAt->copy()->addMinutes(2)]);

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));
    $date = $occurredAt->toDateString();

    $this->getJson("/api/finance/report?from={$date}&to={$date}&per_page=2&ledger_page=1")
        ->assertOk()
        ->assertJsonPath('totals.calls', 3)
        ->assertJsonPath('totals.revenue_cents', 190)
        ->assertJsonPath('totals.cost_cents', 185)
        ->assertJsonPath('rows.0.organization', 'Alpha')
        ->assertJsonPath('rows.0.margin_percent', 16.67)
        ->assertJsonPath('ledger.total', 3)
        ->assertJsonCount(2, 'ledger.data');

    $this->getJson("/api/finance/report?from={$date}&to={$date}&agent_id={$lossAgent->id}&loss_only=1")
        ->assertOk()
        ->assertJsonPath('totals.calls', 1)
        ->assertJsonPath('ledger.data.0.agent', 'Beta agent')
        ->assertJsonPath('ledger.data.0.profit_cents', -20);
});

it('exports filtered call-level finance records', function () {
    $organization = Organization::factory()->create(['name' => 'Ledger customer']);
    $agent = Agent::factory()->for($organization)->create(['name' => 'Ledger agent']);
    CallTransaction::create([
        'organization_id' => $organization->id,
        'agent_id' => $agent->id,
        'cost_cents' => 40,
        'revenue_cents' => 60,
        'occurred_at' => now(),
    ]);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));
    $date = now()->toDateString();

    $this->get("/api/finance/ledger/export?from={$date}&to={$date}")
        ->assertOk()
        ->assertHeader('content-disposition', "attachment; filename=call_ledger_{$date}_{$date}.csv");
});
