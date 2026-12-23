<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePanelSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('web')->user()?->fresh();
        $panel = Filament::getPanel('admin');
        abort_unless($user instanceof User && $user->canAccessPanel($panel), 403);
        if (! self::authorizedSession($request, $user)) {
            return redirect()->guest($panel->getLoginUrl());
        }

        return $next($request);
    }

    public static function authorizedSession(Request $request, User $user): bool
    {
        return $request->session()->get('admin.panel_user') === $user->id
            && $request->session()->get('admin.panel_session') === $request->session()->getId();
    }
}
