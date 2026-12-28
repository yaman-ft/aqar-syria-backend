<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

class RequirePanelSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('web')->user()?->fresh();
        $panel = Filament::getPanel('admin');
        abort_unless($user instanceof User && $user->canAccessPanel($panel), 403);
        if (! self::authorizedSession($request, $user)) {
            if (self::hasPanelBinding($request, $user) || auth('web')->viaRemember()) {
                auth('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $request->session()->flash('admin.session_expired', true);
            }
            abort_if($request->is('api/*'), 403, 'An administration panel session is required.');

            return redirect()->to($panel->getLoginUrl());
        }

        if ($this->meaningfulActivity($request)) {
            $request->session()->put('admin.last_activity_at', now()->getTimestamp());
            if (Livewire::isLivewireRequest()) {
                request()->attributes->set('admin.session_activity', true);
            }
        }

        return $next($request);
    }

    public static function authorizedSession(Request $request, User $user): bool
    {
        return self::hasPanelBinding($request, $user) && ! auth('web')->viaRemember()
            && ($deadlines = self::deadlines($request)) !== []
            && now()->getTimestamp() < min($deadlines);
    }

    public static function deadlines(Request $request): array
    {
        $started = $request->session()->get('admin.authenticated_at');
        $activity = $request->session()->get('admin.last_activity_at');
        if (! is_int($started) || ! is_int($activity) || $activity < $started) {
            return [];
        }

        return [
            'idle' => $activity + 60 * self::minutes('idle_timeout_minutes', 30),
            'absolute' => $started + 60 * self::minutes('absolute_timeout_minutes', 1440),
        ];
    }

    public static function minutes(string $key, int $default): int
    {
        $minutes = filter_var(config('admin.session.'.$key), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $default],
        ]);

        return $minutes === false ? $default : $minutes;
    }

    private static function hasPanelBinding(Request $request, User $user): bool
    {
        return $request->hasSession() && $request->session()->get('admin.panel_user') === $user->id
            && $request->session()->get('admin.panel_session') === $request->session()->getId();
    }

    private function meaningfulActivity(Request $request): bool
    {
        if (! Livewire::isLivewireRequest()) {
            return ! $request->is('api/*', 'admin/attachments/*');
        }

        foreach (request()->input('components', []) as $component) {
            if (! empty($component['updates'])) {
                return true;
            }

            foreach ($component['calls'] ?? [] as $call) {
                if (in_array($call['method'] ?? null, ['mountAction', 'callMountedAction', 'setPage', 'nextPage', 'previousPage', 'sortTable'], true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
