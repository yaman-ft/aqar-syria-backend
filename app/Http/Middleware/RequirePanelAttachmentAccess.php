<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePanelAttachmentAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() || config('admin.require_mfa')) {
            abort_unless($request->user('web')?->getAppAuthenticationSecret(), 403);
        }

        return $next($request);
    }
}
