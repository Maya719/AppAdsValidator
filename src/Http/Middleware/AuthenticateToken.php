<?php

namespace Maya719\AppAds\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks "Authorization: Bearer <token>" against config('app-ads.api.token').
 * With no token configured, every request is rejected.
 */
class AuthenticateToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('app-ads.api.token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
