<?php

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('filters organizations by creation date and feature settings', function () {
    $matching = Organization::factory()->create([
        'is_active' => true,
        'sms_enabled' => false,
        'caller_memory_enabled' => true,
        'created_at' => '2026-03-10 12:00:00',
    ]);
    Organization::factory()->create([
        'is_active' => true,
        'sms_enabled' => true,
        'caller_memory_enabled' => true,
        'created_at' => '2026-03-10 12:00:00',
    ]);
    Organization::factory()->create([
        'is_active' => true,
        'sms_enabled' => false,
        'caller_memory_enabled' => true,
        'created_at' => '2026-02-01 12:00:00',
    ]);

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]));

    $this->getJson('/api/organizations?sms_enabled=0&caller_memory_enabled=1&created_from=2026-03-01&created_to=2026-03-31')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $matching->id);
});

it('allows managers to bulk deactivate and soft delete organizations', function () {
    $actor = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $organizations = Organization::factory()->count(2)->create();
    Sanctum::actingAs($actor);

    $ids = $organizations->modelKeys();

    $this->postJson('/api/organizations/bulk', ['organization_ids' => $ids, 'operation' => 'deactivate'])
        ->assertOk()
        ->assertJsonPath('affected', 2);
    $organizations->each(fn (Organization $organization) => expect($organization->fresh()->is_active)->toBeFalse());

    $this->postJson('/api/organizations/bulk', ['organization_ids' => $ids, 'operation' => 'delete'])
        ->assertOk()
        ->assertJsonPath('affected', 2);

    expect(Organization::query()->count())->toBe(0)
        ->and(Organization::withTrashed()->whereIn('id', $ids)->whereNotNull('deleted_at')->count())->toBe(2);
});

it('shows organization agents and permission-appropriate wallet data', function () {
    $organization = Organization::factory()->create(['wallet_credits' => 4200]);
    $agent = Agent::factory()->for($organization)->create();

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));
    $this->getJson("/api/organizations/{$organization->id}")
        ->assertOk()
        ->assertJsonPath('organization.wallet_credits', 4200)
        ->assertJsonPath('agents.0.id', $agent->id);

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Support]));
    $this->getJson("/api/organizations/{$organization->id}")
        ->assertOk()
        ->assertJsonMissingPath('organization.wallet_credits')
        ->assertJsonMissingPath('transactions');
});

it('allows authorized users to export filtered organizations as csv', function () {
    Organization::factory()->create(['name' => 'Exported organization']);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->get('/api/organizations/export?status=active')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=utf-8')
        ->assertHeader('content-disposition', 'attachment; filename=organizations.csv');
});
