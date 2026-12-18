<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsDealership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->isDealership(), 403, 'This area is restricted to dealership users.');
        abort_unless($user->dealership, 403, 'Your account is not linked to a dealership.');

        return $next($request);
    }
}
