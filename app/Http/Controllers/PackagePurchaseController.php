<?php

namespace App\Http\Controllers;

use App\Actions\Audit\LogAuditEventAction;
use App\Actions\Payments\CreateCheckoutAction;
use App\Enums\PurchaseStatus;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PackagePurchaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'organization_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(PurchaseStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $purchases = PackagePurchase::query()
            ->with(['organization:id,name', 'package:id,name'])
            ->when($filters['organization_id'] ?? null, fn ($query, $id) => $query->where('organization_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($purchases);
    }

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
