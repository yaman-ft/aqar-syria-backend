<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSpaSession
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->attributes->get('sanctum') && $request->hasSession(), 401);

        return $next($request);
    }
}
