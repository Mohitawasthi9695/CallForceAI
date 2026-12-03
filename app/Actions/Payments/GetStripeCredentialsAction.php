<?php

namespace App\Actions\Payments;

use App\Models\PaymentGatewaySetting;

class GetStripeCredentialsAction
{
    public function secret(): string
    {
        $storedSecret = PaymentGatewaySetting::query()->find(1)?->stripe_secret;

        return $storedSecret ?: (string) config('services.stripe.secret');
    }

    public function webhookSecret(): string
    {
        $storedSecret = PaymentGatewaySetting::query()->find(1)?->webhook_secret;

        return $storedSecret ?: (string) config('services.stripe.webhook_secret');
    }
}
