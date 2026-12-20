<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => App\Http\Middleware\EnsureActiveUser::class,
            'business' => App\Http\Middleware\EnsureBusinessAccess::class,
            'superadmin' => App\Http\Middleware\EnsureSuperAdmin::class,
            'customer.session' => App\\Http\\Middleware\\EnsureCustomerSession::class,
            'business.role' => App\Http\Middleware\EnsureBusinessRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
