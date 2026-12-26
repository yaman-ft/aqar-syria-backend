<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureMarketplaceActor;
use App\Http\Middleware\RequirePanelAttachmentAccess;
use App\Http\Middleware\RequirePanelSession;
use App\Http\Middleware\RequireSpaSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));
        $middleware->alias(['spa.session' => RequireSpaSession::class]);
        $middleware->group('spa.auth', ['spa.session', 'auth:web', EnsureAccountIsActive::class, EnsureMarketplaceActor::class]);
        $middleware->group('marketplace.auth', ['spa.auth', 'verified']);
        $middleware->group('platform.auth', ['auth:web', RequirePanelSession::class, RequirePanelAttachmentAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash('token');
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
