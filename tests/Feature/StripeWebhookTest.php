<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_webhook_credits_wallet_once(): void
    {
        config(['services.stripe.webhook_secret' => 'test_secret']);

        $organization = Organization::factory()->create();
        $package = Package::create(['name' => 'Starter', 'price_cents' => 10000, 'credits' => 10000]);
        PackagePurchase::create([
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'price_cents' => 10000,
            'credits' => 10000,
            'stripe_session_id' => 'cs_test_1',
        ]);

        $this->sendWebhook('test_secret')->assertOk();
        $this->sendWebhook('test_secret')->assertOk();

        $this->assertSame(10000, (int) $organization->fresh()->wallet_credits);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        config(['services.stripe.webhook_secret' => 'test_secret']);

        $this->sendWebhook('wrong_secret')->assertStatus(400);
    }

    private function sendWebhook(string $secret)
    {
        $payload = json_encode([
            'id' => 'evt_test_1',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_1',
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'amount_total' => 10000,
            ]],
        ]);

        $time = time();
        $signature = hash_hmac('sha256', "{$time}.{$payload}", $secret);

        return $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
        ], $payload);
    }
}