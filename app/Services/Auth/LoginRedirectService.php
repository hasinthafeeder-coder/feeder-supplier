<?php

namespace App\Services\Auth;

use Feeder\Core\Authorization\Menu\MenuItem;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;

class LoginRedirectService
{
    public function __construct(
        private readonly MenuService $menuService,
        private readonly Router $router,
        private readonly UrlGenerator $url,
    ) {}

    public function resolveDestination(User $user): string
    {
        $user->loadMissing('reorderDeskAccount');

        if ($user->reorderDeskAccount !== null && $this->isAccessibleRoute('reorder-desk.index', $user)) {
            return $this->url->route('reorder-desk.index');
        }

        if ($this->canAccessDashboard($user)) {
            return $this->url->route('dashboard');
        }

        $menu = $this->menuService->getSupplierMenu($user);

        foreach ($menu->getSections() as $section) {
            foreach ($section->getItems() as $item) {
                $routeName = $this->findFirstAccessibleRoute($item, $user);

                if ($routeName !== null) {
                    return $this->url->route($routeName);
                }
            }
        }

        return $this->url->route('portal.no-access');
    }

    private function canAccessDashboard(User $user): bool
    {
        if ($this->isOwnerOrSuperAdmin($user)) {
            return $this->isAccessibleRoute('dashboard', $user);
        }

        return $user->hasPermission('dashboard.view')
            && $this->isAccessibleRoute('dashboard', $user);
    }

    private function findFirstAccessibleRoute(MenuItem $item, User $user): ?string
    {
        if ($item->hasChildren()) {
            foreach ($item->getChildren() as $child) {
                $routeName = $this->findFirstAccessibleRoute($child, $user);

                if ($routeName !== null) {
                    return $routeName;
                }
            }
        }

        $routeName = $item->getRoute();

        if ($routeName === null) {
            return null;
        }

        $itemPermission = $item->getPermission();
        if ($itemPermission !== null && ! $user->hasPermission($itemPermission)) {
            return null;
        }

        return $this->isAccessibleRoute($routeName, $user) ? $routeName : null;
    }

    private function isAccessibleRoute(string $routeName, User $user): bool
    {
        $route = $this->router->getRoutes()->getByName($routeName);

        if (! $route instanceof LaravelRoute) {
            return false;
        }

        if (! in_array('GET', $route->methods(), true)) {
            return false;
        }

        if ($this->hasRequiredParameters($route)) {
            return false;
        }

        return $this->passesRoutePermissionMiddleware($route, $user);
    }

    private function hasRequiredParameters(LaravelRoute $route): bool
    {
        return preg_match('/\{[^}?]+\}/', $route->uri()) === 1;
    }

    private function passesRoutePermissionMiddleware(LaravelRoute $route, User $user): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $expression = substr($middleware, strlen('permission:'));
            $required = array_values(array_filter(array_map(
                static fn (string $slug): string => trim($slug),
                explode('|', $expression),
            )));

            if ($required === []) {
                return false;
            }

            $matched = false;
            foreach ($required as $slug) {
                if ($user->hasPermission($slug)) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    private function isOwnerOrSuperAdmin(User $user): bool
    {
        $userType = $user->user_type instanceof UserType
            ? $user->user_type->value
            : (string) $user->user_type;

        return in_array($userType, [UserType::OWNER->value, UserType::SUPER_ADMIN->value], true);
    }
}
