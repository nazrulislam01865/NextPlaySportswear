<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| Ensure Laravel runtime directories exist
|--------------------------------------------------------------------------
|
| Empty directories are commonly omitted when a project is copied or zipped.
| File-backed sessions, cache, compiled views and logs must exist before the
| framework handles a request. Creating them here keeps local, CI and fresh
| deployments self-healing without routing any request through extra code.
|
*/
$runtimeDirectories = [
    dirname(__DIR__).'/storage/framework/cache/data',
    dirname(__DIR__).'/storage/framework/sessions',
    dirname(__DIR__).'/storage/framework/testing',
    dirname(__DIR__).'/storage/framework/views',
    dirname(__DIR__).'/storage/logs',
    dirname(__DIR__).'/bootstrap/cache',
];

foreach ($runtimeDirectories as $runtimeDirectory) {
    if (! is_dir($runtimeDirectory) && ! mkdir($runtimeDirectory, 0775, true) && ! is_dir($runtimeDirectory)) {
        throw new RuntimeException(sprintf('Unable to create Laravel runtime directory: %s', $runtimeDirectory));
    }
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: ['webhooks/stripe']);

        // Bind every authenticated customer browser session to the user's
        // security version. A password reset increments that version, so all
        // previously issued customer sessions are rejected on their next web
        // request regardless of whether sessions are stored in Redis, SQL or
        // files.
        $middleware->web(append: [
            \App\Http\Middleware\CaptureCartSessionForLogin::class,
            \App\Http\Middleware\EnforceCustomerSessionVersion::class,
        ]);

        $middleware->appendToPriorityList(
            \Illuminate\Session\Middleware\StartSession::class,
            \App\Http\Middleware\CaptureCartSessionForLogin::class,
        );

        // Laravel prioritizes authentication route middleware by default.
        // Check the checkout pause before auth so visitors are directed to the
        // cart instead of the login page; this affects only checkout routes.
        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\EnsureCheckoutIsOpen::class,
        );
        $middleware->redirectGuestsTo(fn (Request $request): string => ($request->is('admin') || $request->is('admin/*'))
            ? route('admin.login')
            : route('login'));
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'admin.hidden' => \App\Http\Middleware\HideAdminRoutesFromStorefrontUsers::class,
            'customer' => \App\Http\Middleware\EnsureCustomer::class,
            'order.manager' => \App\Http\Middleware\EnsureOrderManager::class,
            'admin.permission' => \App\Http\Middleware\EnsureAdminPermission::class,
            'admin.activity' => \App\Http\Middleware\NotifyAdminActivity::class,
            'not.admin' => \App\Http\Middleware\RedirectAdminFromCustomerArea::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || ($request->routeIs('admin.media-library.designs.*') && $request->expectsJson()),
        );
    })->create();
