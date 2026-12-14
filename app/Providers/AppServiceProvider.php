<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Super admins can do anything.
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // Every catalogue permission is a Gate ability: @can('fee_payments.record'), $user->can(...), Gate::allows(...).
        foreach (PermissionRegistry::names() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
