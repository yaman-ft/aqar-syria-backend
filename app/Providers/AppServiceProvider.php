<?php

namespace App\Providers;

use App\Policies\PlatformPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('access-platform-admin', [PlatformPolicy::class, 'access']);

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)->by($this->emailAndIp($request)));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)->by($this->emailAndIp($request)));

        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim(config('app.spa_url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()], '', '&', PHP_QUERY_RFC3986));
    }

    private function emailAndIp(Request $request): string
    {
        $email = $request->input('email');
        $normalized = is_string($email) ? Str::lower(trim($email)) : '';

        return hash('sha256', $normalized).'|'.$request->ip();
    }
}
