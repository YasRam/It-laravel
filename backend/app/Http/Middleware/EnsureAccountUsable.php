<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after authentication on every API call:
 * - a disabled account is signed out at once;
 * - while an account must change its password, only the auth endpoints work.
 */
class EnsureAccountUsable
{
    private const PASSWORD_CHANGE_ALLOWED = ['api/me', 'api/logout', 'api/change-password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, 'Authentication required');
        }
        if ($user?->must_change_password && ! in_array($request->path(), self::PASSWORD_CHANGE_ALLOWED, true)) {
            abort(403, 'Password change required');
        }

        return $next($request);
    }
}
