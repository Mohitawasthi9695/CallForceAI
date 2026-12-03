<?php

namespace App\Http\Controllers;

use App\Actions\Audit\LogAuditEventAction;
use App\Actions\Payments\CreateCheckoutAction;
use App\Models\Organization;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PackagePurchaseController extends Controller
{
    public function store(Request $request, Organization $organization, CreateCheckoutAction $action, LogAuditEventAction $audit): JsonResponse
    {
        $validated = $request->validate([
            'package_id' => ['required', 'integer', 'exists:packages,id'],
        ]);

        $package = Package::query()
            ->where('is_active', true)
            ->find($validated['package_id']);

        if (! $package) {
            throw ValidationException::withMessages([
                'package_id' => 'The selected package is unavailable.',
            ]);
        }

        try {
            $checkout = $action->execute($organization, $package);
        } catch (\Throwable $exception) {
            $audit->execute('payment.checkout_failed', properties: [
                'organization_id' => $organization->id,
                'package_id' => $package->id,
            ]);

            throw $exception;
        }

        $audit->execute('payment.checkout_started', $checkout['purchase'], properties: [
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'amount_cents' => $checkout['purchase']->price_cents,
            'credits' => $checkout['purchase']->credits,
        ]);

        return response()->json(['url' => $checkout['url']]);
    }
}
