<?php

namespace App\Providers;

use App\Models\User;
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
        if (request()->isSecure() || request()->server('HTTPS') === 'on') {
            URL::forceScheme('https');
        }

        // Before Laravel answers any can('...') question, ask our permission tables.
        // true means allowed. null means "no opinion", so other rules can still decide.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ?: null);
    }
}