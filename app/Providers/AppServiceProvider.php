<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        app()->booted(function (): void {
            RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)
                ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
            RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)
                ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
