<?php

namespace App\Http\Middleware;

use App\Models\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->is('api/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');

            // A sustained burst should not create one database row for every 429.
            if ($response->getStatusCode() === 429 && Cache::add('security:limit:'.$request->ip(), true, 60)) {
                SecurityLog::record($request, 'rate_limited', 'blocked', actor: $request->user());
            } elseif ($response->getStatusCode() === 403 && !$request->is('api/auth/*') && $request->user()) {
                SecurityLog::record($request, 'access_denied', 'blocked', actor: $request->user());
            }
        }

        return $response;
    }
}
