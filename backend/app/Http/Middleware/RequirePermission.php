<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * perm:devices.edit[,maps.create] — the user needs one of these permissions in some location.
 * The permissions are remembered for the request, so location checks (Access::canAccessLocation)
 * then require them in the location the request touches.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        foreach ($permissions as $perm) {
            if (Access::can($user, $perm)) {
                $request->attributes->set(Access::NEEDED, $permissions);

                return $next($request);
            }
        }

        abort(403, 'Insufficient permissions');
    }
}
