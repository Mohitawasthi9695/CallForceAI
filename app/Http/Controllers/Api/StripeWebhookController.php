<?php

namespace App\Http\Controllers\Api;

use App\Actions\Payments\CompletePurchaseAction;
use App\Actions\Payments\GetStripeCredentialsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, CompletePurchaseAction $action, GetStripeCredentialsAction $credentials)
    {
        $secret = $credentials->webhookSecret();
        abort_if($secret === '', 400);

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret
            );
        } catch (UnexpectedValueException|SignatureVerificationException) {
            abort(400);
        }

        $session = $event->data->object;

        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
            && $session->payment_status === 'paid') {
            $action->execute($session->id, (int) $session->amount_total);
        }

        return response()->json(['received' => true]);
    }
}
