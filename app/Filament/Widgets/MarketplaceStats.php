<?php

namespace App\Filament\Widgets;

use App\Filament\DashboardMetrics;
use App\Filament\Resources\ListingRenewalResource;
use App\Filament\Resources\ListingReportResource;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\OrganizationApplicationResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VerificationRequestResource;
use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\ListingReport;
use App\Models\Organization;
use App\Models\User;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MarketplaceStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return ListingResource::canViewAny();
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $now = now('UTC');
        $period = [DashboardMetrics::start($now, $this->pageFilters['period'] ?? '30'), $now];
        $listingStatuses = DashboardMetrics::listingStatuses();
        $stats = [
            Stat::make(__('Public listings'), Listing::publiclyVisible()->count())->url(ListingResource::getUrl()),
            Stat::make(__('Pending listing reviews'), $listingStatuses['pending_review'] ?? 0)->url(ListingResource::getUrl()),
            Stat::make(__('Expired listings'), $listingStatuses['expired'] ?? 0),
            Stat::make(__('Pending renewals'), ListingRenewal::query()->where('status', 'pending')->count())->url(ListingRenewalResource::getUrl()),
            Stat::make(__('Active organizations'), Organization::query()->where('status', 'active')->count()),
            Stat::make(__('Pending applications'), Organization::query()->whereNotNull('application_submitted_at')->where('status', 'pending')->count())
                ->url(OrganizationApplicationResource::getUrl()),
            Stat::make(__('Contact requests'), ContactRequest::query()->whereBetween('created_at', $period)->count())
                ->description(__('Selected period (UTC)')),
        ];
        if (UserResource::canViewAny()) {
            $stats[] = Stat::make(__('Users'), User::query()->count())->url(UserResource::getUrl());
            $stats[] = Stat::make(__('Active users'), User::query()->where('status', 'active')->count())->url(UserResource::getUrl());
            $stats[] = Stat::make(__('New registrations'), User::query()->whereBetween('created_at', $period)->count())
                ->description(__('Selected period (UTC)'));
        }
        if (VerificationRequestResource::canViewAny()) {
            array_unshift($stats, Stat::make(__('Pending verifications'), VerificationRequestResource::getNavigationBadge())
                ->color('warning')->url(VerificationRequestResource::pendingUrl()));
        }
        if (ListingReportResource::canViewAny()) {
            $stats[] = Stat::make(__('Open reports'), ListingReport::query()->whereIn('status', ['open', 'under_review'])->count())
                ->url(ListingReportResource::getUrl());
        }

        return $stats;
    }
}
