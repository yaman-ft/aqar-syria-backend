<?php

namespace App\Filament\Pages;

use App\Enums\AuthorizationPermission;
use App\Policies\TrustPolicy;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class SystemHealth extends Page
{
    protected string $view = 'filament.pages.system-health';

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    public static function getNavigationGroup(): ?string
    {
        return __('System');
    }

    public static function getNavigationLabel(): string
    {
        return __('System health');
    }

    public function getTitle(): string
    {
        return __('System health');
    }

    public static function canAccess(): bool
    {
        $user = auth('web')->user()?->fresh();

        return $user && app(TrustPolicy::class)->platform($user, AuthorizationPermission::ViewPlatformSystem);
    }

    public function metrics(): array
    {
        abort_unless(static::canAccess(), 403);

        return [
            __('Unprocessed notification events') => DB::table('marketplace_notification_events')->whereNull('processed_at')->count(),
            __('Marketplace queue jobs') => DB::table('jobs')->where('queue', 'marketplace')->count(),
            __('Failed marketplace jobs') => DB::table('failed_jobs')->where('connection', 'marketplace')->where('queue', 'marketplace')->count(),
            __('Published records past their expiration') => DB::table('listings')->where('publication_status', 'published')
                ->whereNull('deleted_at')->where('expires_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))->count(),
        ];
    }
}
