<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser hardening headers on every response, including error pages and the admin panel. */
class SecurityHeaders
{
    private const ITUNES = 'https://*.mzstatic.com https://*.itunes.apple.com';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        $header = config('security.csp_enforce') ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
        $response->headers->set($header, $this->policy($request, $request->is('admin', 'admin/*')));

        return $response;
    }

    private function policy(Request $request, bool $admin): string
    {
        $host = $request->getHost();
        $port = config('security.reverb_port');
        $sockets = "wss://{$host} ws://{$host}:{$port}";
        $vite = app()->isLocal() ? ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173 ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173' : '';

        $fonts = $admin ? ' https://fonts.bunny.net' : '';
        // Livewire and Alpine evaluate expressions at runtime.
        $scripts = $admin ? "'self' 'unsafe-inline' 'unsafe-eval'" : "'self'";

        return implode('; ', [
            "default-src 'self'",
            "script-src {$scripts}{$vite}",
            "style-src 'self' 'unsafe-inline'{$fonts}".$vite,
            'img-src \'self\' data: '.self::ITUNES,
            "media-src 'self' blob: ".self::ITUNES,
            "connect-src 'self' ".self::ITUNES." {$sockets}{$vite}",
            "font-src 'self' data:{$fonts}".$vite,
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }
}
