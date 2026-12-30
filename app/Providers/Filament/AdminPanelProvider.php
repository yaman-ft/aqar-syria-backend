<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\AdminLogin;
use App\Filament\Pages\SystemHealth;
use App\Filament\Widgets\MarketplaceChart;
use App\Filament\Widgets\MarketplaceStats;
use App\Filament\Widgets\ModerationQueue;
use App\Filament\Widgets\PendingVerifications;
use App\Filament\Widgets\RecentTrustActivity;
use App\Http\Middleware\PrivateResponse;
use App\Http\Middleware\RequirePanelSession;
use App\Http\Middleware\SetAdminLocale;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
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
        Livewire::listen('dehydrate', function ($component): void {
            if (request()->attributes->get('admin.session_activity')) {
                $component->dispatch('admin-session-activity', deadlines: RequirePanelSession::deadlines(request()));
            }
        });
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
                'primary' => array_replace(Color::hex('#0F766E'), [
                    50 => '#F0FDFA',
                    400 => '#14B8A6',
                    600 => '#0F766E',
                    700 => '#115E59',
                ]),
                'success' => Color::Emerald,
                'warning' => Color::Orange,
            ])
            ->font(fn () => app()->isLocale('ar') ? 'Tajawal' : 'Inter')
            ->brandName('AqarSyriaNL')
            ->brandLogo(asset('aqarsyrianl-wordmark.png'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('aqarsyrianl-icon.png'))
            ->authGuard('web')
            ->login(AdminLogin::class)
            ->multiFactorAuthentication([AppAuthentication::make()], isRequired: app()->isProduction() || config('admin.require_mfa'))
            ->globalSearch(false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([AdminDashboard::class, SystemHealth::class])
            ->widgets([MarketplaceStats::class, PendingVerifications::class, MarketplaceChart::class, ModerationQueue::class, RecentTrustActivity::class])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin-theme'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.admin-session-warning'))
            ->navigationGroups(array_map(
                fn (string $group) => NavigationGroup::make()->label(fn () => __($group)),
                ['Overview', 'Accounts', 'Organizations', 'Marketplace', 'Moderation', 'Reference Data', 'System'],
            ))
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
