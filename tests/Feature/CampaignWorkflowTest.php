<?php

use App\Actions\Audit\LogAuditEventAction;
use App\Enums\UserRole;
use App\Jobs\CallContactJob;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('imports, de-duplicates, and preserves campaign contact context and custom fields', function () {
    $organization = Organization::factory()->create(['wallet_credits' => 50000, 'is_active' => true]);
    $agent = Agent::factory()->for($organization)->create(['direction' => 'outbound', 'is_active' => true]);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Support]));
    $file = UploadedFile::fake()->createWithContent('contacts.csv', "name,phone,context,customer_type\nJane,+14155552671,renewal,priority\nDuplicate,+14155552671,ignored,standard\n");

    $this->postJson('/api/campaigns', [
        'name' => 'Renewals',
        'agent_id' => $agent->id,
        'outbound_number' => '+14155550000',
        'file' => $file,
    ])->assertCreated()->assertJsonPath('contacts_count', 1);

    $this->assertDatabaseHas('campaign_contacts', [
        'phone' => '+14155552671',
        'name' => 'Jane',
        'context' => 'renewal',
    ]);
    expect(CampaignContact::query()->sole()->custom_fields)->toBe(['customer_type' => 'priority']);
    expect(Campaign::query()->sole()->outbound_number)->toBe('+14155550000');
});

it('rejects campaign contacts that do not use e164 phone numbers', function () {
    $organization = Organization::factory()->create(['is_active' => true]);
    $agent = Agent::factory()->for($organization)->create(['direction' => 'outbound', 'is_active' => true]);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Support]));

    $this->postJson('/api/campaigns', [
        'name' => 'Invalid contacts',
        'agent_id' => $agent->id,
        'outbound_number' => '+14155550000',
        'file' => UploadedFile::fake()->createWithContent('contacts.csv', "name,phone\nJane,415-555-2671\n"),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');
});

it('prevents starting another active campaign for the same agent and stops remaining contacts', function () {
    $organization = Organization::factory()->create(['wallet_credits' => 50000, 'is_active' => true]);
    $agent = Agent::factory()->for($organization)->create(['direction' => 'outbound', 'is_active' => true]);
    $first = Campaign::create([
        'organization_id' => $organization->id,
        'agent_id' => $agent->id,
        'outbound_number' => '+14155550000',
        'name' => 'First campaign',
    ]);
    $first->contacts()->create(['name' => 'One', 'phone' => '+14155552671']);
    $second = Campaign::create([
        'organization_id' => $organization->id,
        'agent_id' => $agent->id,
        'outbound_number' => '+14155550000',
        'name' => 'Second campaign',
    ]);
    $second->contacts()->create(['name' => 'Two', 'phone' => '+14155552672']);
    Queue::fake([CallContactJob::class]);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Support]));

    $this->postJson("/api/campaigns/{$first->id}/start")->assertAccepted();
    $this->postJson("/api/campaigns/{$second->id}/start")->assertConflict();
    $this->postJson("/api/campaigns/{$first->id}/pause")->assertOk();
    $this->postJson("/api/campaigns/{$first->id}/stop")->assertOk();

    expect($first->fresh()->status)->toBe('stopped')
        ->and($first->contacts()->sole()->status)->toBe('cancelled')
        ->and($second->fresh()->status)->toBe('draft');
});

it('does not allow finance users to control campaigns', function () {
    $organization = Organization::factory()->create();
    $campaign = Campaign::create([
        'organization_id' => $organization->id,
        'agent_id' => Agent::factory()->for($organization)->create()->id,
        'name' => 'Protected campaign',
    ]);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->postJson("/api/campaigns/{$campaign->id}/stop")->assertForbidden();
});

it('writes a finance transaction for each simulated campaign call', function () {
    $organization = Organization::factory()->create(['wallet_credits' => 50000, 'is_active' => true]);
    $agent = Agent::factory()->for($organization)->create(['direction' => 'outbound', 'is_active' => true]);
    $campaign = Campaign::create([
        'organization_id' => $organization->id,
        'agent_id' => $agent->id,
        'name' => 'Ledger campaign',
        'status' => 'running',
    ]);
    $contact = $campaign->contacts()->create(['name' => 'Test contact', 'phone' => '+14155552671']);

    (new CallContactJob($contact->id))->handle(app(LogAuditEventAction::class));

    expect(CallTransaction::query()->where('organization_id', $organization->id)->count())->toBe(1)
        ->and($organization->fresh()->wallet_credits)->toBeLessThan(50000);
});
