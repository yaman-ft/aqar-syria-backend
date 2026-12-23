<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = app()->getLocale();
        app()->setLocale(config('admin.locale') === 'ar' ? 'ar' : 'en');
        try {
            return $next($request);
        } finally {
            app()->setLocale($previous);
        }
    }
}
