<?php

use App\Enums\UserRole;
use App\Models\PaymentGatewaySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.stripe.secret', '');
    config()->set('services.stripe.webhook_secret', '');
});

it('encrypts and never returns gateway credentials', function (): void {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]));

    $response = $this->patchJson('/api/payment-gateway-settings', [
        'stripe_secret' => 'sk_test_private_value',
        'webhook_secret' => 'whsec_private_value',
    ])->assertOk()
        ->assertJsonPath('stripe_secret_configured', true)
        ->assertJsonPath('webhook_secret_configured', true)
        ->assertJsonMissing(['stripe_secret' => 'sk_test_private_value'])
        ->assertJsonMissing(['webhook_secret' => 'whsec_private_value']);

    expect(PaymentGatewaySetting::query()->findOrFail(1)->stripe_secret)->toBe('sk_test_private_value')
        ->and(PaymentGatewaySetting::query()->findOrFail(1)->getRawOriginal('stripe_secret'))->not->toBe('sk_test_private_value')
        ->and($response->json())->not->toHaveKey('stripe_secret')
        ->and($response->json())->not->toHaveKey('webhook_secret');
});

it('denies payment settings access to finance users', function (): void {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->getJson('/api/payment-gateway-settings')->assertForbidden();
    $this->patchJson('/api/payment-gateway-settings', ['stripe_secret' => 'sk_test_hidden'])->assertForbidden();
});

it('rejects live Stripe keys in the test-mode settings form', function (): void {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]));

    $this->patchJson('/api/payment-gateway-settings', ['stripe_secret' => 'sk_live_not_allowed'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('stripe_secret');
});
