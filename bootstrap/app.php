<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Theme;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Render's proxy every request would otherwise share the proxy's IP, and so every rate limit.
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
        // Written by the theme picker in the browser, so it cannot be encrypted.
        $middleware->encryptCookies(except: [Theme::COOKIE]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Inertia would show an error page in a box over the game: load it as the page instead. A partial
        // reload is the page refreshing itself, and must not take away what the person is doing.
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            $failed = $request->isMethod('GET') && $request->header('X-Inertia')
                && ! $request->header('X-Inertia-Partial-Component') && $response->getStatusCode() >= 400;

            return $failed && ! config('app.debug') ? Inertia::location($request->fullUrl()) : $response;
        });
    })->create();
