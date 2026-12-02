<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define( $permission->value, fn (User $user) => in_array($permission, $user->role->permissions(), true));
        }
        
    }
}
