<?php

use App\Actions\Payments\CreateCheckoutAction;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

it('returns the checkout URL for an active package', function () {
    $organization = Organization::factory()->create();
    $package = Package::create([
        'name' => 'Starter',
        'price_cents' => 10000,
        'credits' => 10000,
    ]);
    $url = 'https://checkout.stripe.com/c/pay/cs_test_example';

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->mock(CreateCheckoutAction::class, function (MockInterface $mock) use ($organization, $package, $url): void {
        $mock->shouldReceive('execute')
            ->once()
            ->withArgs(fn (Organization $requestedOrganization, Package $requestedPackage): bool => $requestedOrganization->is($organization) && $requestedPackage->is($package)
            )
            ->andReturn([
                'purchase' => new PackagePurchase,
                'url' => $url,
            ]);
    });

    $this->postJson("/api/organizations/{$organization->id}/purchases", [
        'package_id' => $package->id,
    ])
        ->assertOk()
        ->assertExactJson(['url' => $url]);
});

it('rejects inactive packages without starting checkout', function () {
    $organization = Organization::factory()->create();
    $package = Package::create([
        'name' => 'Inactive',
        'price_cents' => 10000,
        'credits' => 10000,
        'is_active' => false,
    ]);

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Finance]));

    $this->mock(CreateCheckoutAction::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('execute');
    });

    $this->postJson("/api/organizations/{$organization->id}/purchases", [
        'package_id' => $package->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('package_id');
});
