<?php

namespace App\Filament\Widgets;

use App\Filament\DashboardMetrics;
use App\Filament\Resources\ListingRenewalResource;
use App\Filament\Resources\ListingReportResource;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\OrganizationApplicationResource;
use App\Filament\Resources\OrganizationResource;
use App\Filament\Resources\PropertyResource;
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
use Livewire\Attributes\Locked;

class MarketplaceStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected ?string $pollingInterval = null;

    #[Locked]
    public bool $secondary = false;

    protected function getHeading(): ?string
    {
        return $this->secondary ? __('admin.dashboard.marketplace_totals') : __('admin.dashboard.operating_metrics');
    }

    public static function canView(): bool
    {
        return ListingResource::canViewAny();
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $now = now('UTC');
        $selection = DashboardMetrics::selection($this->pageFilters['period'] ?? null);
        $period = [DashboardMetrics::start($now, $selection), $now];
        if ($this->secondary) {
            return $this->marketplaceTotals($period);
        }

        $listingStatuses = DashboardMetrics::listingStatuses();
        $stats = [
            Stat::make(__('Public listings'), Listing::publiclyVisible()->count())->icon('heroicon-o-globe-alt')
                ->url(ListingResource::getUrl(parameters: ['filters' => ['publicly_visible' => ['isActive' => true]]])),
            Stat::make(__('Pending listing reviews'), $listingStatuses['pending_review'] ?? 0)->icon('heroicon-o-clipboard-document-check')
                ->url(ListingResource::filteredUrl('publication_status', 'pending_review')),
            Stat::make(__('Expired listings'), $listingStatuses['expired'] ?? 0)->icon('heroicon-o-clock')
                ->url(ListingResource::getUrl(parameters: ['filters' => ['effective_expiration' => ['isActive' => true]]])),
            Stat::make(__('Pending renewals'), ListingRenewal::query()->where('status', 'pending')->count())->icon('heroicon-o-arrow-path')
                ->url(ListingRenewalResource::filteredUrl('status', 'pending')),
            Stat::make(__('Pending applications'), Organization::query()->whereNotNull('application_submitted_at')->where('status', 'pending')->count())
                ->icon('heroicon-o-building-office')->url(OrganizationApplicationResource::filteredUrl('status', 'pending')),
        ];
        if (UserResource::canViewAny()) {
            $stats[] = Stat::make(__('New registrations'), User::query()->whereBetween('created_at', $period)->count())
                ->icon('heroicon-o-user-plus')->description(__('Selected period (UTC)'))
                ->url(UserResource::filteredUrl('registration', $selection));
        }
        if (VerificationRequestResource::canViewAny()) {
            array_unshift($stats, Stat::make(__('Pending verifications'), VerificationRequestResource::getNavigationBadge())
                ->icon('heroicon-o-shield-check')->color('warning')->url(VerificationRequestResource::pendingUrl()));
        }
        if (ListingReportResource::canViewAny()) {
            $stats[] = Stat::make(__('Open reports'), ListingReport::query()->where('status', 'open')->count())
                ->icon('heroicon-o-flag')->url(ListingReportResource::filteredUrl('status', 'open'));
        }

        return $stats;
    }

    private function marketplaceTotals(array $period): array
    {
        $stats = [
            Stat::make(__('Active organizations'), Organization::query()->where('status', 'active')->count())
                ->icon('heroicon-o-building-office')->url(OrganizationResource::filteredUrl('status', 'active')),
            Stat::make(__('Contact requests'), ContactRequest::query()->whereBetween('created_at', $period)->count())
                ->icon('heroicon-o-chat-bubble-left-right')->description(__('Selected period (UTC)')),
        ];
        if (PropertyResource::canViewAny()) {
            $stats[] = Stat::make(__('Properties'), PropertyResource::getEloquentQuery()->count())
                ->icon('heroicon-o-home-modern')->url(PropertyResource::getUrl());
        }
        if (UserResource::canViewAny()) {
            $users = UserResource::getEloquentQuery()
                ->selectRaw("COUNT(*) AS total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active")->first();
            $stats[] = Stat::make(__('Users'), (int) $users->total)->icon('heroicon-o-users')->url(UserResource::getUrl());
            $stats[] = Stat::make(__('Active users'), (int) $users->active)
                ->icon('heroicon-o-user-circle')->url(UserResource::filteredUrl('status', 'active'));
        }

        return $stats;
    }
}
