<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureAdminPermission;
use App\Models\User;
use App\Support\AdminRbac;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminRoutePermissionCoverageTest extends TestCase
{
    public function test_every_registered_admin_method_has_an_expected_access_policy(): void
    {
        $signIn = ['admin.login' => ['GET', 'HEAD'], 'admin.login.store' => ['POST']];
        $ownSession = [
            'admin.logout' => ['POST'],
            'admin.notifications.index' => ['GET', 'HEAD'],
            'admin.notifications.feed' => ['GET', 'HEAD'],
            'admin.notifications.read-all' => ['POST'],
            'admin.notifications.read' => ['POST'],
            'admin.notifications.pusher-auth' => ['POST'],
        ];
        $disabled = [
            'admin.payment-methods.create' => ['GET', 'HEAD'],
            'admin.payment-methods.edit' => ['GET', 'HEAD'],
            'admin.payment-methods.store' => ['POST'],
            'admin.payment-methods.update' => ['PUT', 'PATCH'],
            'admin.payment-methods.destroy' => ['DELETE'],
        ];
        $keys = array_column(AdminRbac::permissions(), 'key');
        $covered = 0;
        $exceptions = [];

        foreach (Routes::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! preg_match('#^admin(?:/|$)#', $route->uri()) && ! str_starts_with((string) $name, 'admin.')) {
                continue;
            }

            self::assertStringStartsWith('admin.', (string) $name, $route->uri());
            $middleware = $route->gatherMiddleware();
            self::assertContains('web', $middleware, $name);
            self::assertContains('admin.hidden', $middleware, $name);

            foreach ($route->methods() as $method) {
                $context = $method.' '.$name;
                $covered++;

                if (isset($signIn[$name])) {
                    self::assertContains($method, $signIn[$name], $context);
                    self::assertNotContains('auth:admin', $middleware, $context);
                    self::assertNotContains('admin.permission', $middleware, $context);
                    if ($method === 'POST') {
                        self::assertContains('throttle:admin-login', $middleware, $context);
                    }
                    $exceptions[$name][] = $method;
                    continue;
                }

                foreach (['auth:admin', 'admin', 'admin.permission'] as $guard) {
                    self::assertContains($guard, $middleware, $context);
                }

                $module = $name === 'admin.modules.show' ? 'orders' : null;
                $request = $this->requestForRoute($route, $method, $module);
                $permission = AdminRbac::permissionForRoute($name, $request);

                if (isset($ownSession[$name])) {
                    self::assertContains($method, $ownSession[$name], $context);
                    self::assertNull($permission, $context);
                    self::assertTrue(AdminRbac::isSessionScopedRoute($name, $method), $context);
                    $exceptions[$name][] = $method;
                    continue;
                }

                if (isset($disabled[$name])) {
                    self::assertContains($method, $disabled[$name], $context);
                    self::assertTrue(AdminRbac::isDisabledRoute($name), $context);
                    self::assertNull($permission, $context);
                    $exceptions[$name][] = $method;
                    continue;
                }

                self::assertFalse(AdminRbac::isSessionScopedRoute($name, $method), $context);
                self::assertFalse(AdminRbac::isDisabledRoute($name), $context);
                self::assertContains($permission, $keys, $context);
                if (! $request->isMethodSafe()) {
                    self::assertStringEndsWith('.manage', (string) $permission, $context);
                }
                foreach ($middleware as $guard) {
                    if (str_starts_with($guard, 'admin.permission:')) {
                        self::assertSame($permission, substr($guard, strlen('admin.permission:')), $context);
                    }
                }
                if ($prerequisite = AdminRbac::prerequisitePermissionForRoute($name)) {
                    self::assertContains($prerequisite, $keys, $context);
                }
            }
        }

        self::assertGreaterThan(0, $covered);
        self::assertEquals($signIn + $ownSession + $disabled, $exceptions);
    }

    public function test_every_allowed_dynamic_module_has_its_expected_read_permission(): void
    {
        $route = Routes::getRoutes()->getByName('admin.modules.show');
        self::assertNotNull($route);

        $expected = [
            'inventory' => 'products.view',
            'content' => 'homepage_sections.view',
            'shipping' => 'shipping.view',
            'payments' => 'payment_methods.view',
            'discounts' => 'coupons.view',
            'orders' => 'orders.view',
        ];
        self::assertEqualsCanonicalizing(array_keys($expected), explode('|', $route->wheres['module']));

        foreach ($expected as $module => $permission) {
            $request = $this->requestForRoute($route, 'GET', $module);
            self::assertSame($permission, AdminRbac::permissionForRoute($route->getName(), $request), $module);
        }
    }

    #[DataProvider('routePolicies')]
    public function test_middleware_enforces_the_admin_policy(string $name, string $method, int $expectedStatus): void
    {
        // Use a synthetic user and no database. Super Admin retains all named
        // permissions but still cannot bypass missing write classification.
        $this->actingAs((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), 'admin');
        $request = $this->requestForRoute((new Route($method, 'admin/policy-fixture', []))->name($name), $method);

        try {
            $response = app(EnsureAdminPermission::class)->handle($request, static fn () => response('', 204));
            $status = $response->getStatusCode();
        } catch (HttpException $exception) {
            $status = $exception->getStatusCode();
        }

        self::assertSame($expectedStatus, $status);
    }

    public static function routePolicies(): array
    {
        return [
            'unclassified read' => ['admin.new-module.index', 'GET', 403],
            'unclassified write' => ['admin.new-module.store', 'POST', 403],
            'write with read fallback' => ['admin.products.new-action', 'POST', 403],
            'write with undeclared manage permission' => ['admin.payment-methods.new-action.store', 'POST', 403],
            'read with named permission' => ['admin.products.index', 'GET', 204],
            'write with named permission' => ['admin.products.store', 'POST', 204],
            'logout self service' => ['admin.logout', 'POST', 204],
            'personal notification read' => ['admin.notifications.feed', 'HEAD', 204],
            'personal notification update' => ['admin.notifications.read', 'POST', 204],
            'method outside personal exception' => ['admin.notifications.feed', 'POST', 403],
            'new name outside personal exception' => ['admin.notifications.new-action', 'POST', 403],
            'disabled payment edit' => ['admin.payment-methods.edit', 'GET', 403],
            'disabled payment update' => ['admin.payment-methods.update', 'PUT', 403],
            'design update with both permissions' => ['admin.media-library.designs.group-update', 'PATCH', 204],
            'quotation draft with both permissions' => ['admin.bulk-quotes.draft', 'POST', 204],
        ];
    }

    private function requestForRoute(Route $route, string $method, ?string $module = null): Request
    {
        $bound = clone $route;
        $uri = str_replace('{module}', $module ?? 'orders', $route->uri());
        $request = Request::create('/'.$uri, $method);
        $bound->bind($request);
        $request->setRouteResolver(static fn () => $bound);

        return $request;
    }
}
