<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces instant backchannel single logout across all Laravel session drivers (Redis, database, file).
 */
class EnsureSsoSessionValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $ssoAuthAt = $request->session()->get('sso.authenticated_at');

        if ($user && $ssoAuthAt !== null && $user->sso_session_invalidated_at !== null) {
            if ($user->sso_session_invalidated_at->getTimestamp() >= (int) $ssoAuthAt) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()
                    ->route('login')
                    ->with('error', 'You were signed out by Poltera SSO.');
            }
        }

        return $next($request);
    }
}
