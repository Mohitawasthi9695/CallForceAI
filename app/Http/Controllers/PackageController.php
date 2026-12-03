<?php

namespace App\Http\Controllers;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PackageController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json(Package::query()->orderBy('id')->get());
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, LogAuditEventAction $audit): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_cents' => ['required', 'integer', 'min:1'],
            'credits' => ['required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $package = Package::create($validated);
        $audit->execute('package.created', $package, newValues: $package->only(['name', 'price_cents', 'credits', 'is_active']));

        return response()->json($package, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Package $package)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Package $package)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Package $package, LogAuditEventAction $audit): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'price_cents' => ['sometimes', 'required', 'integer', 'min:1'],
            'credits' => ['sometimes', 'required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $auditedFields = ['name', 'price_cents', 'credits', 'is_active'];
        $oldValues = $package->only($auditedFields);
        $package->update($validated);
        $package->refresh();

        $changedOldValues = [];
        $changedNewValues = [];

        foreach (array_intersect($auditedFields, array_keys($validated)) as $field) {
            $newValue = $package->getAttribute($field);

            if ($oldValues[$field] !== $newValue) {
                $changedOldValues[$field] = $oldValues[$field];
                $changedNewValues[$field] = $newValue;
            }
        }

        if ($changedNewValues !== []) {
            $audit->execute('package.updated', $package, $changedOldValues, $changedNewValues);
        }

        return response()->json($package);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Package $package, LogAuditEventAction $audit): Response
    {
        $oldValues = $package->only(['name', 'price_cents', 'credits', 'is_active']);
        $package->delete();
        $audit->execute('package.deleted', $package, $oldValues);

        return response()->noContent();
    }
}
