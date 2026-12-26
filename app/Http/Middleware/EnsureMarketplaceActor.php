<?php

namespace App\Http\Middleware;

use App\Enums\AuthorizationRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMarketplaceActor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        abort_if($user && ($request->session()->get('admin.panel_user') === $user->getKey()
            || $user->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD)), 403,
            'Website administrator accounts cannot use marketplace sessions.');

        return $next($request);
    }
}
