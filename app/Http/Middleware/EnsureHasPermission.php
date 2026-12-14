<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('permission:fee_payments.view')  or  'permission:a.view|b.view' (any of).
 */
class EnsureHasPermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();

        abort_unless($user && $user->hasAnyPermission(explode('|', $permissions)), 403, 'You do not have permission to access this page.');

        return $next($request);
    }
}
