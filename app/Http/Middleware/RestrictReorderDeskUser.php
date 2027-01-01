<?php

namespace App\Http\Middleware;

use Closure;
use Feeder\Core\Models\User;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictReorderDeskUser
{
    public function __construct(
        private readonly ReorderDeskAccess $access,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $this->access->isDeskUser($user)) {
            return $next($request);
        }

        if ($this->isAllowed($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'This account can only access the Manufacturer Reorder Desk.');
        }

        return redirect()->route('reorder-desk.index');
    }

    private function isAllowed(Request $request): bool
    {
        $routeName = $request->route()?->getName();

        if (! is_string($routeName)) {
            return false;
        }

        if (in_array($routeName, ['logout', 'reorder-desk.index', 'reorder-desk.search'], true)) {
            return true;
        }

        return str_starts_with($routeName, 'reorder-desk.');
    }
}
