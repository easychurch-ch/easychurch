<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Rechte-Schlüssel aus config/permissions.php als Gates: @can('people.read'), middleware('can:people.write')
        Gate::before(function (User $user, string $ability) {
            return array_key_exists($ability, config('permissions')) ? Permissions::can($user, $ability) : null;
        });
    }
}
