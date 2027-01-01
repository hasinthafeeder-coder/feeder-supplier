<?php

namespace App\Providers;

use App\Support\Navbar\AuthenticatedNavbarIdentity;
use Feeder\Core\Authorization\Menu\Menu;
use Feeder\Core\Authorization\Services\MenuService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('supplier-registration-invitation', function (Request $request) {
            return Limit::perMinutes(15, 30)->by($request->ip());
        });

        View::composer('layout_main.app', function ($view) {
            $user = auth()->user();

            $menu = $user
                ? app(MenuService::class)->getForUser($user)
                : new Menu;

            $view->with('menu', $menu);
            $view->with(
                'navbarIdentity',
                app(AuthenticatedNavbarIdentity::class)->forUser($user),
            );
        });
    }
}
