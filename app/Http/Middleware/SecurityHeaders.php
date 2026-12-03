<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for the admin UI and API (not for the public ad
 * endpoints, which use PublicAdHeaders).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Ad previews set their own sandbox CSP; do not override it.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        $maxAge = (int) config('adserver.hsts_max_age');
        if ($maxAge > 0 && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', "max-age={$maxAge}; includeSubDomains");
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $policy = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self' https://accounts.google.com",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "img-src 'self' data: https:",
            // Rewarded creative previews may come from the Liberty network's host.
            "media-src 'self' https: http://localhost:* http://127.0.0.1:*",
        ];

        // Vite's dev server serves scripts/styles from another origin, so
        // the strict script/style policy is only enforced outside "local".
        if (! app()->isLocal()) {
            $policy[] = "script-src 'self'";
            $policy[] = "style-src 'self'";
        } else {
            $policy[] = "script-src 'self' 'unsafe-inline' http://localhost:* http://127.0.0.1:*";
            $policy[] = "style-src 'self' 'unsafe-inline' http://localhost:* http://127.0.0.1:*";
            $policy[] = "connect-src 'self' ws://localhost:* ws://127.0.0.1:*";
        }

        return implode('; ', $policy);
    }
}
