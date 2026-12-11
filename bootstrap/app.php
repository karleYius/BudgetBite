<?php

use App\Http\Middleware\EnsureEligibleAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireAdministrator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureEligibleAccount::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->prependToPriorityList(SubstituteBindings::class, RequireAdministrator::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureEligibleAccount::class);
        $middleware->prependToPriorityList(RequireAdministrator::class, EnsureEligibleAccount::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $exception) {
            if (app()->isProduction()) {
                logger()->error('A database request failed.', ['sqlstate' => $exception->errorInfo[0] ?? null]);

                return false;
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
