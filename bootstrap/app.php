<?php

use App\Http\Middleware\AuthenticateSensorKey;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'sensor.key' => AuthenticateSensorKey::class,
        ]);
        // Tenant MUST be resolved before route-model binding, otherwise scoped binding can't work.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => true); // API-only app

        // Safe, uniform error bodies: no stack traces, SQL or class names ever leave the app.
        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e) => response()->json(['message' => 'Resource not found.'], 404));
        $exceptions->render(fn (AccessDeniedHttpException $e) => response()->json(['message' => 'This action is unauthorized.'], 403));
        $exceptions->render(fn (AuthenticationException $e) => response()->json(['message' => 'Unauthenticated.'], 401));
        $exceptions->render(fn (TooManyRequestsHttpException $e) => response()->json(['message' => 'Too many requests.'], 429, $e->getHeaders()));
    })->create();
