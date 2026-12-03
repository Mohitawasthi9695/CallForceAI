<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('records organization changes and shows them to super admins', function () {
    $actor = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $organization = Organization::factory()->create(['name' => 'Before']);
    Sanctum::actingAs($actor);

    $this->patchJson("/api/organizations/{$organization->id}", [
        'name' => 'After',
        'email' => 'changed@example.test',
        'phone' => '+15551234567',
    ])->assertOk();

    $log = AuditLog::query()->sole();

    expect($log->event)->toBe('organization.updated')
        ->and($log->actor_id)->toBe($actor->id)
        ->and($log->subject_id)->toBe($organization->id)
        ->and($log->old_values)->toBe(['name' => 'Before'])
        ->and($log->new_values)->toBe(['name' => 'After']);

    $this->getJson('/api/audit-logs')
        ->assertOk()
        ->assertJsonPath('data.0.event', 'organization.updated')
        ->assertJsonPath('data.0.actor.name', $actor->name);
});

it('forbids finance users from viewing the audit log', function () {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->getJson('/api/audit-logs')->assertForbidden();
});

it('rejects guests from viewing the audit log with 401', function () {
    $this->getJson('/api/audit-logs')->assertUnauthorized();
});
