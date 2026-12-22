<?php

namespace App\Http\Middleware;

use App\Support\AdminRbac;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        Auth::shouldUse('admin');

        $user = Auth::guard('admin')->user();
        $routeName = $request->route()?->getName();
        abort_if(AdminRbac::isDisabledRoute($routeName), 403, 'Payment method configuration is read-only for NextPlay administrators.');

        $requiredPermission = $permission ?: AdminRbac::permissionForRoute($routeName, $request);

        abort_unless($user, 403);

        if ($requiredPermission === null) {
            abort_unless(AdminRbac::isSessionScopedRoute($routeName, $request->method()), 403);

            return $next($request);
        }

        // New write actions must resolve to a manage grant. A generic
        // resource's read fallback must never authorize a state change.
        abort_unless(AdminRbac::hasDeclaredPermission($requiredPermission), 403);
        abort_if(! $request->isMethodSafe() && ! str_ends_with($requiredPermission, '.manage'), 403);

        $prerequisitePermission = AdminRbac::prerequisitePermissionForRoute($routeName);
        abort_if($prerequisitePermission && ! $user->canAdmin($prerequisitePermission), 403);

        if (! $user->canAdmin($requiredPermission)) {
            $productDetailFallbackPermission = match ($requiredPermission) {
                'product_detail_controls.view' => 'products.view',
                'product_detail_controls.manage' => 'products.manage',
                default => null,
            };

            if (! $productDetailFallbackPermission || ! $user->canAdmin($productDetailFallbackPermission)) {
                abort(403, 'You do not have permission to access this admin section.');
            }
        }

        if (AdminRbac::requiresDeletePermission($request) && ! $user->canDeleteAdminRecords()) {
            if ($request->expectsJson()) {
                abort(403, 'Delete permission is required.');
            }

            return redirect()->back()->with('status', 'Delete permission is required. A Super Admin can grant it from Role Matrix.');
        }

        return $next($request);
    }
}
