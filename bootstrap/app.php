<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionHandler;
use App\Http\Middleware\Api\RejectNonJsonRequests;
use App\Http\Middleware\ResolveLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();

        // Global run covers 404s and errors thrown before routing, but the user is not known yet.
        $middleware->append([
            ResolveLocale::class,
        ]);

        // Second run after authentication, so the user's preferred locale applies.
        $middleware->web(
            append: [ResolveLocale::class],
        );
        $middleware->api(
            append: [ResolveLocale::class],
            prepend: [RejectNonJsonRequests::class],
        );
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolveLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->render(function (Throwable $e, Request $request) {
            /** @var ApiExceptionHandler $handler */
            $handler = App::make(ApiExceptionHandler::class);

            return $handler($e, $request);
        });
    })->create();
