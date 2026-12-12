<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\User;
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
        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        Gate::define(
            'view-order',
            fn (User $user, Order $order): bool => $user->isAdmin()
                || $order->user_id === $user->id
                || ($user->businessProfile !== null && $order->orderBusinesses()->where('business_id', $user->businessProfile->id)->exists()),
        );
    }
}
