<?php

namespace App\Http\Middleware;

use App\Services\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the RPM update API with the admin-generated API token,
 * sent as "Authorization: Bearer <token>" (or the legacy "token" field).
 */
class AuthenticateApiToken
{
    public function __construct(private ApiToken $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->input('token');

        if (! is_string($token) || ! $this->tokens->check($token)) {
            return response()->json(['error' => 'Invalid API Token'], 403);
        }

        return $next($request);
    }
}
