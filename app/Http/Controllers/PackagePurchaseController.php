<?php

namespace App\Http\Controllers;

use App\Actions\Payments\CreateCheckoutAction;
use App\Models\Organization;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PackagePurchaseController extends Controller
{
    public function store(Request $request, Organization $organization, CreateCheckoutAction $action): JsonResponse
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

        $checkout = $action->execute($organization, $package);

        return response()->json(['url' => $checkout['url']]);
    }
}
