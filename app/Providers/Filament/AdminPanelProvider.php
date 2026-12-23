<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\AdminLogin;
use App\Filament\Pages\SystemHealth;
use App\Filament\Widgets\MarketplaceStats;
use App\Http\Middleware\PrivateResponse;
use App\Http\Middleware\RequirePanelSession;
use App\Http\Middleware\SetAdminLocale;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([EnsureMultiFactorAuthenticationIsEnabled::class]);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
             ->spa()
        ->spaUrlExceptions(fn (): array => [
            url('/admin'),
            url('/admin/posts'),
        ])
            ->id('admin')
            ->path('admin')
                ->colors([
            'danger' => Color::Rose,
            'gray' => Color::Gray,
            'info' => Color::Blue,
            'primary' => Color::Emerald,
            'success' => Color::Emerald,
            'warning' => Color::Orange,
        ])
        ->font('Cairo')
            ->brandName('AqarSyriaNL')
            ->authGuard('web')
            ->login(AdminLogin::class)
            ->multiFactorAuthentication([AppAuthentication::make()], isRequired: app()->isProduction() || config('admin.require_mfa'))
            // ->colors(['primary' => Color::Teal])
            ->globalSearch(false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([AdminDashboard::class, SystemHealth::class])
            ->widgets([MarketplaceStats::class])
            ->navigationGroups(['Accounts', 'Marketplace', 'Moderation', 'Reference Data', 'System'])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                PrivateResponse::class,
            ])
            ->middleware([SetAdminLocale::class], isPersistent: true)
            ->authMiddleware([Authenticate::class, RequirePanelSession::class], isPersistent: true);
    }
}
