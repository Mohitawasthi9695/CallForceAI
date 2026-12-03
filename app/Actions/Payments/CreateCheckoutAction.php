<?php

namespace App\Actions\Payments;

use App\Enums\PurchaseStatus;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use Stripe\StripeClient;
use Throwable;

class CreateCheckoutAction
{
    public function __construct(private readonly GetStripeCredentialsAction $credentials) {}

    /** @return array{purchase: PackagePurchase, url: string} */
    public function execute(Organization $organization, Package $package): array
    {
        $purchase = PackagePurchase::create([
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'price_cents' => $package->price_cents,
            'credits' => $package->credits,
            'status' => PurchaseStatus::Pending,
        ]);

        try {
            $session = (new StripeClient($this->credentials->secret()))->checkout->sessions->create([
                'mode' => 'payment',
                'client_reference_id' => (string) $purchase->id,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => config('services.stripe.currency'),
                        'unit_amount' => $purchase->price_cents,
                        'product_data' => ['name' => "{$package->name} credits"],
                    ],
                ]],
                'success_url' => rtrim((string) config('services.frontend_url'), '/').'/payment/success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => rtrim((string) config('services.frontend_url'), '/').'/payment/cancel',
            ]);
        } catch (Throwable $e) {
            $purchase->update(['status' => PurchaseStatus::Failed]);
            throw $e;
        }

        $purchase->update(['stripe_session_id' => $session->id]);

        return ['purchase' => $purchase, 'url' => $session->url];
    }
}
