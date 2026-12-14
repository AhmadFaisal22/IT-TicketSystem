<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $browser = $user->currentAccessToken() instanceof TransientToken;

        $lifetime = (int) config('session.lifetime') * 60;
        $now = now()->timestamp;
        $expired = $browser && ($request->session()->get('helpdesk.version') !== $user->session_version
            || $now - $request->session()->get('helpdesk.active_at', 0) >= $lifetime);

        if ($user->active === false || $expired) {
            if ($browser) {
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // The open ticket view periodically refreshes comments. Background
        // reads must not indefinitely extend an unattended browser session.
        if (! $browser || $request->header('X-Helpdesk-Background') === '1' || $request->is('api/auth/logout')) {
            return $next($request);
        }

        $request->session()->put('helpdesk.active_at', $now);
        $response = $next($request);
        $response->headers->set('X-Session-Idle-Seconds', (string) $lifetime);

        return $response;
    }
}
