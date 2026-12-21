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
        RateLimiter::for('organization-application', fn (Request $request) => Limit::perMinute(5)->by($this->accountOrIp($request)));
        RateLimiter::for('organization-invite', fn (Request $request) => Limit::perMinute(6)->by($this->accountOrIp($request)));
        RateLimiter::for('organization-invite-response', fn (Request $request) => Limit::perMinute(10)->by($this->accountOrIp($request)));

        RateLimiter::for('listing-reports', fn (Request $request) => Limit::perMinute(config('trust.reports_per_minute'))->by($this->accountOrIp($request)));
        RateLimiter::for('verifications', fn (Request $request) => Limit::perMinute(3)->by($this->accountOrIp($request)));

        RateLimiter::for('contact-requests', fn (Request $request) => [
            Limit::perMinute(max(1, config('contact_requests.per_minute')))->by('minute:'.$this->accountOrIp($request)),
            Limit::perDay(max(1, config('contact_requests.per_day')))->by('day:'.$this->accountOrIp($request)),
        ]);

        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim(config('app.spa_url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()], '', '&', PHP_QUERY_RFC3986));
    }

    private function emailAndIp(Request $request): string
    {
        $email = $request->input('email');
        $normalized = is_string($email) ? Str::lower(trim($email)) : '';

        return hash('sha256', $normalized).'|'.$request->ip();
    }

    private function accountOrIp(Request $request): string
    {
        return (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
    }
}
