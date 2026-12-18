<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\User;
use App\Services\CmsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        Gate::define(
            'view-order',
            fn (User $user, Order $order): bool => $user->isAdmin()
                || $order->user_id === $user->id
                || ($user->businessProfile !== null && $order->orderBusinesses()->where('business_id', $user->businessProfile->id)->exists()),
        );

        View::composer(['layouts.app', 'layouts.auth', 'layouts.dashboard', 'home', 'catalog.index'], function ($view): void {
            if (! $view->offsetExists('cms')) {
                $view->with('cms', app(CmsService::class)->all());
            }
        });
    }
}
