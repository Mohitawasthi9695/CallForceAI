<?php

namespace App\Http\Controllers\Api;

use App\Actions\Audit\LogAuditEventAction;
use App\Actions\Payments\GetStripeCredentialsAction;
use App\Http\Controllers\Controller;
use App\Models\PaymentGatewaySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentGatewaySettingsController extends Controller
{
    public function show(GetStripeCredentialsAction $credentials): array
    {
        $setting = PaymentGatewaySetting::query()->find(1);

        return [
            'stripe_secret_configured' => $credentials->secret() !== '',
            'webhook_secret_configured' => $credentials->webhookSecret() !== '',
            'stripe_secret_source' => $setting?->stripe_secret ? 'database' : ($credentials->secret() !== '' ? 'environment' : 'unconfigured'),
            'webhook_secret_source' => $setting?->webhook_secret ? 'database' : ($credentials->webhookSecret() !== '' ? 'environment' : 'unconfigured'),
            'currency' => config('services.stripe.currency'),
        ];
    }

    public function update(Request $request, LogAuditEventAction $audit): array
    {
        $validated = $request->validate([
            'stripe_secret' => ['nullable', 'string', 'max:500', 'regex:/^sk_test_/'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'clear_stripe_secret' => ['sometimes', 'boolean'],
            'clear_webhook_secret' => ['sometimes', 'boolean'],
        ]);

        if (($validated['clear_stripe_secret'] ?? false) && config('services.stripe.secret')) {
            throw ValidationException::withMessages([
                'clear_stripe_secret' => 'The environment Stripe key remains active. Remove it from the server environment to disable it.',
            ]);
        }

        if (($validated['clear_webhook_secret'] ?? false) && config('services.stripe.webhook_secret')) {
            throw ValidationException::withMessages([
                'clear_webhook_secret' => 'The environment webhook secret remains active. Remove it from the server environment to disable it.',
            ]);
        }

        $setting = DB::transaction(function () use ($validated, $request): PaymentGatewaySetting {
            $setting = PaymentGatewaySetting::query()->find(1) ?? new PaymentGatewaySetting(['id' => 1]);
            $setting->setAttribute($setting->getKeyName(), 1);

            if (array_key_exists('stripe_secret', $validated) && $validated['stripe_secret'] !== null && $validated['stripe_secret'] !== '') {
                $setting->stripe_secret = $validated['stripe_secret'];
            } elseif ($validated['clear_stripe_secret'] ?? false) {
                $setting->stripe_secret = null;
            }

            if (array_key_exists('webhook_secret', $validated) && $validated['webhook_secret'] !== null && $validated['webhook_secret'] !== '') {
                $setting->webhook_secret = $validated['webhook_secret'];
            } elseif ($validated['clear_webhook_secret'] ?? false) {
                $setting->webhook_secret = null;
            }

            $setting->updated_by = $request->user()->id;
            $setting->save();

            return $setting;
        });

        $audit->execute('payment_gateway.settings_updated', $setting, properties: [
            'stripe_secret_configured' => (bool) $setting->stripe_secret,
            'webhook_secret_configured' => (bool) $setting->webhook_secret,
        ]);

        return $this->show(app(GetStripeCredentialsAction::class));
    }
}
