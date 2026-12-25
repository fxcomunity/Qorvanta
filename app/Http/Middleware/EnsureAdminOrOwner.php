<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts access to the Admin & Owner Panel to users with role "admin" or "owner".
 */
class EnsureAdminOrOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isAdminOrOwner()) {
            abort(403, 'Access denied. Admin or Owner role is required.');
        }

        return $next($request);
    }
}
