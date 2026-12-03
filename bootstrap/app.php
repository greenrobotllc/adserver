<?php

use App\Http\Middleware\ApplyTimezone;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\PublicAdHeaders;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Public ad serving: no session, cookies or CSRF.
            Route::middleware('serve')->group(base_path('routes/serve.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->group('serve', [
            PublicAdHeaders::class,
            ApplyTimezone::class,
            SubstituteBindings::class,
        ]);

        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->api(append: [SecurityHeaders::class]);

        $middleware->alias([
            'timezone' => ApplyTimezone::class,
            'api.token' => AuthenticateApiToken::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*', 'getadmobile/*') || $request->expectsJson(),
        );
    })->create();
