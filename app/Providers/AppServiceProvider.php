<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        // Spatie: the Super Admin role passes every permission check.
        \Illuminate\Support\Facades\Gate::before(fn ($user) => $user->hasRole('Super Admin') ? true : null);
    }
}
