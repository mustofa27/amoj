<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            abort(403, 'Your account is not authorized to access this resource.');
        }

        if (! in_array($user->role->value, $roles, true)) {
            abort(403, 'Insufficient role permissions.');
        }

        return $next($request);
    }
}
